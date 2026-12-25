<?php

namespace Tests\Feature;

use App\Http\Controllers\InstitutionController;
use App\Models\Institution;
use App\Models\InstitutionRole;
use App\Models\OfflineSyncOperation;
use App\Models\User;
use App\Services\OfflineSyncService;
use App\Support\InstitutionTranslator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class InstitutionSystemHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function createInstitutionAndAdmin(): array
    {
        $institution = Institution::create([
            'name' => 'Sys School',
            'slug' => 'sys-school',
            'code' => 'SCH-SYS',
            'eiin' => '887766',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'address' => '123 Road',
            'phone' => '01700000088',
            'email' => 'sys@example.test',
            'status' => 'active',
        ]);

        $admin = User::create([
            'institution_id' => $institution->id,
            'name' => 'Sys Admin',
            'email' => 'sys-admin@example.test',
            'password' => bcrypt('password'),
            'role' => 'institution_admin',
            'status' => 'active',
        ]);

        return [$institution, $admin];
    }

    public function test_default_academic_year_is_dynamic_and_not_hardcoded_to_2026(): void
    {
        [$institution, $admin] = $this->createInstitutionAndAdmin();

        $this->travelTo(Carbon::create(2028, 3, 15));
        $this->actingAs($admin);

        $controller = app(InstitutionController::class);
        $year = $controller->getActiveAcademicYear($institution);

        $this->assertNotNull($year);
        $this->assertSame('2028', $year->name);
        $this->assertSame('2028-01-01', $year->start_date->toDateString());
        $this->assertSame('2028-12-31', $year->end_date->toDateString());
        $this->assertTrue($year->is_current);
    }

    public function test_logout_route_only_accepts_post_and_rejects_get(): void
    {
        [, $admin] = $this->createInstitutionAndAdmin();

        $this->actingAs($admin)
            ->get('/logout')
            ->assertStatus(405);

        $this->assertAuthenticatedAs($admin);

        $this->actingAs($admin)
            ->post(route('logout'))
            ->assertRedirect();

        $this->assertGuest();
    }

    public function test_offline_sync_uses_real_actor_type_and_hides_internal_exception_details(): void
    {
        [$institution] = $this->createInstitutionAndAdmin();

        $role = InstitutionRole::create([
            'institution_id' => $institution->id,
            'name' => 'Teacher Role',
            'slug' => 'teacher-role',
            'permissions' => ['manage_calendar_notices', 'manage_attendance'],
            'is_active' => true,
        ]);

        $teacherUser = User::create([
            'institution_id' => $institution->id,
            'institution_role_id' => $role->id,
            'name' => 'Teacher Actor',
            'email' => 'teacher-actor@example.test',
            'password' => bcrypt('password'),
            'role' => 'teacher',
            'status' => 'active',
        ]);

        // 1. Offline Sync Push records real actor_type ('teacher'), NOT 'institution_admin'
        $this->actingAs($teacherUser)
            ->postJson(route('institution.offline-sync.push'), [
                'operations' => [
                    [
                        'client_mutation_id' => 'mut-teacher-actor-1',
                        'entity_type' => 'notice',
                        'operation' => 'create',
                        'payload' => [
                            'title' => 'Offline Notice',
                            'content' => 'Notice content from teacher',
                        ],
                    ],
                ],
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('offline_sync_operations', [
            'client_mutation_id' => 'mut-teacher-actor-1',
            'actor_type' => 'teacher',
            'user_id' => $teacherUser->id,
        ]);

        // 2. Internal exception is logged and sanitized (never exposes raw SQL/exception message)
        Log::spy();
        $faultyService = new class extends OfflineSyncService
        {
            protected function applyNotice(array $payload, string $operation, ?int $institutionId, User $user, string $actorType, string $clientMutationId, ?Carbon $baseVersionAt): array
            {
                throw new \RuntimeException('SQLSTATE[42S22]: Sensitive internal DB column error');
            }
        };

        $result = $faultyService->pushBatch([
            [
                'client_mutation_id' => 'mut-internal-err-1',
                'entity_type' => 'notice',
                'payload' => ['title' => 'Boom'],
            ],
        ], $teacherUser, 'teacher', $institution->id);

        $this->assertSame(1, $result['summary']['failed']);
        $this->assertStringNotContainsString('SQLSTATE', $result['results'][0]['message']);
        $this->assertStringNotContainsString('Sensitive internal DB', $result['results'][0]['message']);
        $this->assertSame('mut-internal-err-1', $result['results'][0]['trace_id']);
        $this->assertDatabaseHas('offline_sync_operations', [
            'client_mutation_id' => 'mut-internal-err-1',
            'status' => OfflineSyncOperation::STATUS_FAILED,
        ]);
        Log::shouldHaveReceived('error')->once();
    }

    public function test_institution_locale_persists_to_database_and_formats_numbers_and_dates(): void
    {
        [$institution, $admin] = $this->createInstitutionAndAdmin();

        $this->actingAs($admin)
            ->get(route('institution.locale.switch', ['locale' => 'en']))
            ->assertRedirect();

        $this->assertSame('en', $admin->fresh()->preferred_locale);
        $this->assertSame('en', $institution->fresh()->preferred_locale);

        // Number & date formatting helpers
        $this->assertSame('১,২৫০.৫০', InstitutionTranslator::formatNumber(1250.5, 'bn', 2));
        $this->assertSame('1,250.50', InstitutionTranslator::formatNumber(1250.5, 'en', 2));
        $this->assertSame('25 Dec 2026', InstitutionTranslator::formatDate('2026-12-25', 'en', 'd M Y'));
        $this->assertStringContainsString('২০২৬', InstitutionTranslator::formatDate('2026-12-25', 'bn', 'd M Y'));
    }
}
