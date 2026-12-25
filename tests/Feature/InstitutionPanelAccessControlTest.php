<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\InstitutionAccessSession;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class InstitutionPanelAccessControlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_super_admin_enters_in_read_only_mode_records_reason_and_time_and_blocks_unauthorized_mutations(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $institution = Institution::where('status', 'active')->firstOrFail();

        // Missing reason fails validation
        $this->actingAs($superAdmin)
            ->post(route('super-admin.institutions.access', $institution->id), [
                'access_mode' => 'read_only',
                'reason' => '',
            ])
            ->assertSessionHasErrors('reason');

        // Enter in Read-Only Observation Mode with reason
        $this->actingAs($superAdmin)
            ->post(route('super-admin.institutions.access', $institution->id), [
                'access_mode' => 'read_only',
                'reason' => 'অভিযোগ ও সাপোর্ট যাচাই',
            ])
            ->assertRedirect(route('institution.dashboard'));

        $accessSession = InstitutionAccessSession::firstOrFail();
        $this->assertSame('read_only', $accessSession->access_mode);
        $this->assertSame('অভিযোগ ও সাপোর্ট যাচাই', $accessSession->reason);
        $this->assertSame($superAdmin->id, $accessSession->actor_id);
        $this->assertSame($institution->id, $accessSession->institution_id);
        $this->assertNotNull($accessSession->entered_at);
        $this->assertSame('active', $accessSession->status);

        // Observation (GET) succeeds and renders Read-Only banner with reason
        $this->actingAs($superAdmin)
            ->get(route('institution.dashboard'))
            ->assertOk()
            ->assertSee('পর্যবেক্ষণ মোড')
            ->assertSee('পরিবর্তন বন্ধ')
            ->assertSee('অভিযোগ ও সাপোর্ট যাচাই');

        // Any mutation (POST) in Read-Only Mode is strictly BLOCKED (403) and logged
        $initialNoticeCount = Notice::count();
        $this->actingAs($superAdmin)
            ->post(route('institution.notices.store'), [
                'title' => 'অননুমোদিত পরিবর্তন',
                'content' => 'Read-Only মোডে এটি ব্লক হওয়া উচিত।',
                'audience' => 'all',
            ])
            ->assertStatus(403);

        $this->assertSame($initialNoticeCount, Notice::count());
        $this->assertDatabaseHas('activity_logs', [
            'category' => 'security',
            'action' => 'institution.write_blocked',
            'institution_id' => $institution->id,
        ]);

        // Exiting records exited_at and marks session ended
        $this->actingAs($superAdmin)
            ->post(route('super-admin.portals.exit'))
            ->assertRedirect(route('super-admin.portals'));

        $accessSession->refresh();
        $this->assertSame('ended', $accessSession->status);
        $this->assertNotNull($accessSession->exited_at);
    }

    public function test_special_write_access_is_separately_controlled_time_limited_and_revocable(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $institution = Institution::where('status', 'active')->firstOrFail();

        // Support staff with ONLY inspect_portals (NO special_institution_access)
        $readOnlyStaff = User::create([
            'name' => 'Read Only Inspector',
            'email' => 'readonly.inspector@eshikkha.com',
            'password' => Hash::make('password'),
            'role' => 'super_admin_staff',
            'admin_permissions' => ['view_dashboard', 'inspect_portals'],
            'status' => 'active',
        ]);

        // 1. Staff without special_institution_access is BLOCKED (403) from requesting special_write
        $this->actingAs($readOnlyStaff)
            ->post(route('super-admin.institutions.access', $institution->id), [
                'access_mode' => 'special_write',
                'duration_minutes' => 15,
                'reason' => 'জরুরি পরিবর্তনের চেষ্টা',
            ])
            ->assertStatus(403);

        $this->assertDatabaseHas('activity_logs', [
            'actor_id' => $readOnlyStaff->id,
            'category' => 'security',
            'action' => 'institution.special_access_denied',
        ]);

        // 2. Super Admin (who has special_institution_access) enters with Special Write Access (15 min)
        $this->actingAs($superAdmin)
            ->post(route('super-admin.institutions.access', $institution->id), [
                'access_mode' => 'special_write',
                'duration_minutes' => 15,
                'reason' => 'প্রতিষ্ঠানের অনুরোধে জরুরি বিজ্ঞপ্তি প্রকাশ',
            ])
            ->assertRedirect(route('institution.dashboard'));

        $specialSession = InstitutionAccessSession::where('access_mode', 'special_write')->firstOrFail();
        $this->assertTrue($specialSession->allowsWrite());
        $this->assertNotNull($specialSession->expires_at);

        // Authorized mutation SUCCEEDS under active Special Write Access
        $this->actingAs($superAdmin)
            ->post(route('institution.notices.store'), [
                'title' => 'বিশেষ অ্যাক্সেসে প্রকাশিত নোটিশ',
                'content' => 'সুনির্দিষ্ট কারণসহ অনুমোদিত পরিবর্তন।',
                'audience' => 'all',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('notices', [
            'institution_id' => $institution->id,
            'title' => 'বিশেষ অ্যাক্সেসে প্রকাশিত নোটিশ',
        ]);

        // Every allowed mutation under Special Write Access is audit-logged
        $this->assertDatabaseHas('activity_logs', [
            'actor_id' => $superAdmin->id,
            'category' => 'security',
            'action' => 'institution.special_write_action',
            'institution_id' => $institution->id,
        ]);

        // 2b. Switching to a DIFFERENT institution blocks writes even while Special Write session for Institution A is active
        $otherInstitution = Institution::where('id', '!=', $institution->id)->first();
        if ($otherInstitution) {
            $this->actingAs($superAdmin)
                ->withSession([
                    'super_admin_access_session_id' => $specialSession->id,
                    'super_admin_inspecting' => true,
                    'active_institution_id' => $otherInstitution->id,
                ])
                ->post(route('institution.notices.store'), [
                    'title' => 'অন্য প্রতিষ্ঠানে অননুমোদিত পরিবর্তন',
                    'content' => 'প্রতিষ্ঠান আইডি না মেলায় এটি ব্লক হতে হবে।',
                    'audience' => 'all',
                ])
                ->assertStatus(403);

            $this->assertDatabaseMissing('notices', [
                'institution_id' => $otherInstitution->id,
                'title' => 'অন্য প্রতিষ্ঠানে অননুমোদিত পরিবর্তন',
            ]);

            // Restore session to original institution for expiry & revoke checks
            session(['active_institution_id' => $institution->id]);
        }

        // 3. Once the special session expires, writes are automatically BLOCKED (403)
        $specialSession->update(['expires_at' => now()->subMinute()]);

        $this->actingAs($superAdmin)
            ->post(route('institution.notices.store'), [
                'title' => 'মেয়াদোত্তীর্ণ সেশনে পরিবর্তন',
                'content' => 'এটি ব্লক হতে হবে।',
                'audience' => 'all',
            ])
            ->assertStatus(403);

        $specialSession->refresh();
        $this->assertSame('expired', $specialSession->status);

        // 4. Active session can be immediately revoked by authorized admin
        $specialSession->update(['status' => 'active', 'expires_at' => now()->addMinutes(30)]);

        // Staff without special_institution_access cannot revoke
        $this->actingAs($readOnlyStaff)
            ->post(route('super-admin.portals.sessions.revoke', $specialSession->id))
            ->assertStatus(403);

        // Super Admin revokes the session
        $this->actingAs($superAdmin)
            ->post(route('super-admin.portals.sessions.revoke', $specialSession->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $specialSession->refresh();
        $this->assertSame('revoked', $specialSession->status);
        $this->assertSame($superAdmin->id, $specialSession->revoked_by_user_id);
        $this->assertDatabaseHas('activity_logs', [
            'category' => 'security',
            'action' => 'institution.access_revoked',
        ]);
    }
}
