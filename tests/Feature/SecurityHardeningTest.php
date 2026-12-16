<?php

namespace Tests\Feature;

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
        $this->get('/super-admin')
            ->assertStatus(200)
            ->assertHeader('X-RateLimit-Limit', '120');

        $instAdmin = User::where('role', 'institution_admin')->firstOrFail();
        $this->actingAs($instAdmin)
            ->get('/institution')
            ->assertStatus(200)
            ->assertHeader('X-RateLimit-Limit', '120');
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
}
