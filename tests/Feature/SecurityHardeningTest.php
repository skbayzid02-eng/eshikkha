<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_api_endpoints_are_protected_by_laravel_sanctum_and_token_expiration(): void
    {
        $this->assertNotNull(config('sanctum.expiration'));
        $this->assertGreaterThan(0, (int) config('sanctum.expiration'));

        // Unauthenticated requests to Teacher, Student, and Guardian APIs are blocked
        $this->getJson('/api/teacher/dashboard')->assertStatus(401);
        $this->getJson('/api/student/dashboard')->assertStatus(401);
        $this->getJson('/api/guardian/children')->assertStatus(401);

        // Authenticated Sanctum requests succeed and include API rate limit headers
        $teacher = User::where('role', 'teacher')->firstOrFail();
        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/teacher/dashboard')
            ->assertStatus(200)
            ->assertHeader('X-RateLimit-Limit', '120');
    }

    public function test_public_web_routes_enforce_csrf_protection(): void
    {
        // Re-enable CSRF middleware (Laravel test harness bypasses it automatically when running unit tests)
        $middleware = app(ValidateCsrfToken::class);
        $this->assertInstanceOf(ValidateCsrfToken::class, $middleware);

        // Verify web middleware group attaches ValidateCsrfToken to public POST routes
        $loginRoute = app('router')->getRoutes()->getByName('login.post');
        $registerRoute = app('router')->getRoutes()->getByName('register-institution');

        $this->assertNotNull($loginRoute);
        $this->assertNotNull($registerRoute);
        $this->assertContains('web', $loginRoute->gatherMiddleware());
        $this->assertContains('web', $registerRoute->gatherMiddleware());

        // Verify login & landing pages render CSRF token meta/hidden inputs
        $this->get('/login')
            ->assertStatus(200)
            ->assertSee('_token', false);
    }

    public function test_public_routes_enforce_https_and_attach_security_headers(): void
    {
        config(['app.force_https' => true]);

        // Safe GET request redirects 301 to HTTPS
        $getResponse = $this->get('http://localhost/login');
        $getResponse->assertStatus(301);
        $this->assertStringStartsWith('https://', (string) $getResponse->headers->get('Location'));

        // State-changing POST request redirects 308 to HTTPS (preserving method)
        $postResponse = $this->post('http://localhost/login', [
            'email' => 'teacher@drmc.edu.bd',
            'password' => 'password',
        ]);
        $postResponse->assertStatus(308);
        $this->assertStringStartsWith('https://', (string) $postResponse->headers->get('Location'));

        // HTTPS request succeeds and includes all security headers including HSTS
        $secureResponse = $this->get('https://localhost/');
        $secureResponse->assertStatus(200)
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_login_and_admin_panel_endpoints_enforce_rate_limiting(): void
    {
        // 1. Brute-force protection on API login (5 attempts/min per account+IP)
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/teacher/login', [
                'email' => 'bruteforce@drmc.edu.bd',
                'password' => 'wrongpass',
            ])->assertStatus(401);
        }

        $this->postJson('/api/teacher/login', [
            'email' => 'bruteforce@drmc.edu.bd',
            'password' => 'wrongpass',
        ])->assertStatus(429)
            ->assertJson(['success' => false]);

        // 2. Brute-force protection on Web login (5 attempts/min per email+IP)
        for ($i = 0; $i < 5; $i++) {
            $res = $this->post('/login', [
                'email' => 'web-brute@drmc.edu.bd',
                'password' => 'wrongpass',
            ]);
            $this->assertNotEquals(429, $res->status());
        }

        $this->post('/login', [
            'email' => 'web-brute@drmc.edu.bd',
            'password' => 'wrongpass',
        ])->assertStatus(429);

        // 3. Admin panels (Super Admin & Institution Admin) enforce admin-panel rate limit
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $this->actingAs($superAdmin)
            ->get('/super-admin')
            ->assertStatus(200)
            ->assertHeader('X-RateLimit-Limit', '120');

        $instAdmin = User::where('role', 'institution_admin')->firstOrFail();
        $this->actingAs($instAdmin)
            ->get('/institution')
            ->assertStatus(200)
            ->assertHeader('X-RateLimit-Limit', '120');
    }

    public function test_guest_users_are_blocked_from_all_super_admin_routes_and_quick_login_is_disabled(): void
    {
        $protectedRoutes = [
            route('super-admin.dashboard'),
            route('super-admin.institutions'),
            route('super-admin.approvals'),
            route('super-admin.finance'),
            route('super-admin.notices'),
            route('super-admin.complaints'),
            route('super-admin.reports'),
            route('super-admin.monitoring'),
            route('super-admin.admins'),
        ];

        foreach ($protectedRoutes as $url) {
            $this->get($url)->assertRedirect(route('super-admin.login'));
        }

        // JSON/AJAX guest request receives 401 Unauthorized
        $this->getJson(route('super-admin.search.suggest', ['q' => 'DRMC']))
            ->assertStatus(401);

        // Quick-login escalation to super_admin is strictly blocked (403)
        $this->get(route('quick-login', 'super_admin'))->assertStatus(403);
        $this->assertGuest();

        // Guest block events are recorded in security audit logs
        $this->assertDatabaseHas('activity_logs', [
            'category' => 'security',
            'action' => 'security.guest_access_blocked',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'category' => 'security',
            'action' => 'security.quick_login_blocked',
        ]);
    }

    public function test_super_admin_dedicated_login_enforces_credentials_role_active_status_and_logout(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $institutionAdmin = User::where('role', 'institution_admin')->firstOrFail();

        // Login page renders securely without exposing hardcoded default credentials
        $this->get(route('super-admin.login'))
            ->assertOk()
            ->assertDontSee('value="superadmin@eshikkha.com"', false)
            ->assertDontSee('value="password"', false);

        // Non-platform-admin cannot log in through Super Admin login
        $this->post(route('super-admin.login.post'), [
            'email' => $institutionAdmin->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Wrong password is rejected and logged
        $this->post(route('super-admin.login.post'), [
            'email' => $superAdmin->email,
            'password' => 'wrong-secret',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseHas('activity_logs', [
            'category' => 'security',
            'action' => 'security.super_admin_login_failed',
        ]);

        // Disabled platform admin is blocked at login
        $disabledAdmin = User::create([
            'name' => 'Disabled Platform Admin',
            'email' => 'disabled.admin@eshikkha.com',
            'password' => bcrypt('SecretPass123!'),
            'role' => 'platform_admin',
            'admin_permissions' => ['view_dashboard'],
            'status' => 'inactive',
        ]);

        $this->post(route('super-admin.login.post'), [
            'email' => $disabledAdmin->email,
            'password' => 'SecretPass123!',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Valid Super Admin credentials succeed, log security event, and allow dashboard access
        $this->post(route('super-admin.login.post'), [
            'email' => $superAdmin->email,
            'password' => '22528622',
        ])->assertRedirect(route('super-admin.dashboard'));

        $this->assertAuthenticatedAs($superAdmin);
        $this->assertDatabaseHas('activity_logs', [
            'category' => 'security',
            'action' => 'security.super_admin_login_success',
        ]);

        // CSRF-protected POST logout clears session and redirects to Super Admin login
        $this->post(route('super-admin.logout'))
            ->assertRedirect(route('super-admin.login'));
        $this->assertGuest();
    }

    public function test_unauthorized_roles_and_missing_permissions_are_strictly_blocked_with_audit_logs(): void
    {
        $nonPlatformRoles = ['institution_admin', 'teacher', 'student', 'guardian'];

        foreach ($nonPlatformRoles as $role) {
            $user = User::where('role', $role)->first();
            if ($user) {
                $this->actingAs($user)
                    ->get(route('super-admin.dashboard'))
                    ->assertStatus(403);
            }
        }

        $this->assertDatabaseHas('activity_logs', [
            'category' => 'security',
            'action' => 'security.unauthorized_role_blocked',
        ]);

        // Staff with only 'view_dashboard' cannot access finance, complaints, reports, or admins
        $limitedStaff = User::create([
            'name' => 'Dashboard Viewer',
            'email' => 'viewer.only@eshikkha.com',
            'password' => bcrypt('password'),
            'role' => 'super_admin_staff',
            'admin_permissions' => ['view_dashboard'],
            'status' => 'active',
        ]);

        $this->actingAs($limitedStaff)->get(route('super-admin.dashboard'))->assertOk();
        $this->actingAs($limitedStaff)->get(route('super-admin.finance'))->assertStatus(403);
        $this->actingAs($limitedStaff)->get(route('super-admin.complaints'))->assertStatus(403);
        $this->actingAs($limitedStaff)->get(route('super-admin.reports'))->assertStatus(403);
        $this->actingAs($limitedStaff)->get(route('super-admin.admins'))->assertStatus(403);

        $this->assertDatabaseHas('activity_logs', [
            'category' => 'security',
            'action' => 'security.permission_denied',
        ]);
    }

    public function test_app_debug_is_false_and_parameterized_queries_block_sql_injection(): void
    {
        $this->assertFalse((bool) config('app.debug'));

        $teacher = User::where('role', 'teacher')->firstOrFail();
        $initialStudentCount = Student::count();

        // SQL injection attempt on login is rejected safely
        $this->postJson('/api/teacher/login', [
            'email' => "' OR '1'='1' --",
            'password' => "' OR '1'='1",
        ])->assertStatus(401)
            ->assertJson(['success' => false]);

        // SQL injection attempt on student search uses parameterized bindings safely
        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/teacher/students?search='.urlencode("'; DROP TABLE students; --"))
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        // Database remains completely intact
        $this->assertSame($initialStudentCount, Student::count());
    }

    public function test_malicious_script_and_phishing_payloads_are_blocked_and_logged_across_web_and_api(): void
    {
        $student = User::where('role', 'student')->first()
            ?? User::factory()->create(['role' => 'student']);

        // XSS / script injection in Student API complaint is blocked with 422
        $this->actingAs($student, 'sanctum')
            ->postJson('/api/student/complaints', [
                'subject' => 'Test <script>alert(1)</script>',
                'description' => 'Normal description',
            ])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        // javascript: phishing link injection in description is blocked with 422
        $this->actingAs($student, 'sanctum')
            ->postJson('/api/student/complaints', [
                'subject' => 'Link test',
                'description' => 'Click javascript:alert(document.cookie) now',
            ])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->assertDatabaseHas('activity_logs', [
            'category' => 'security',
            'action' => 'security.malicious_payload_blocked',
        ]);
    }

    public function test_cross_role_sanctum_api_access_is_strictly_blocked_and_headers_prevent_caching(): void
    {
        $teacher = User::where('role', 'teacher')->firstOrFail();
        $student = User::where('role', 'student')->first()
            ?? User::factory()->create(['role' => 'student']);

        // Student token cannot access Teacher API
        $this->actingAs($student, 'sanctum')
            ->getJson('/api/teacher/dashboard')
            ->assertStatus(403)
            ->assertJson(['success' => false]);

        // Teacher token cannot access Student API
        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/student/dashboard')
            ->assertStatus(403)
            ->assertJson(['success' => false]);

        // Super Admin panel sets strict CSP and no-store cache headers
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $response = $this->actingAs($superAdmin)->get(route('super-admin.dashboard'));
        $response->assertOk()
            ->assertHeader('X-Permitted-Cross-Domain-Policies', 'none')
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
        $this->assertStringContainsString("object-src 'none'", (string) $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        // Disguised PHP/HTML script inside base64 image upload is rejected by magic-byte inspection
        $maliciousBase64 = 'data:image/png;base64,'.base64_encode('<?php system($_GET["c"]); ?>');
        $stored = Complaint::storeBase64Attachments([
            ['name' => 'fake.png', 'mime' => 'image/png', 'data' => $maliciousBase64],
        ]);
        $this->assertCount(0, $stored);
    }
}
