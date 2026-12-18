<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Services\Admin\AdminMfaService;
use Database\Seeders\ContentPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AdminSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ContentPermissionsSeeder::class);
    }

    public function test_admin_navigation_remains_available_from_the_mobile_menu(): void
    {
        $admin = $this->createStaff('administrator');

        $this->actingAs($admin, 'admin')
            ->withSession([
                'admin_session_version' => (int) $admin->admin_session_version,
                'admin_mfa.verified_at' => now()->timestamp,
            ])
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('aria-label="Open navigation menu"', false)
            ->assertSee('aria-label="Administrator menu"', false)
            ->assertSee(route('admin.content.questions.index'), false)
            ->assertSee(route('admin.security'), false);
    }

    public function test_administrator_can_open_mock_exam_blueprint_pages(): void
    {
        $admin = $this->createStaff('administrator');

        $this->actingAs($admin, 'admin')
            ->withSession([
                'admin_session_version' => (int) $admin->admin_session_version,
                'admin_mfa.verified_at' => now()->timestamp,
            ])
            ->get(route('admin.mock-exams.index'))
            ->assertOk();

        $this->get(route('admin.mock-exams.create'))->assertOk();
    }

    public function test_administrator_can_open_question_creation_form(): void
    {
        $admin = $this->createStaff('administrator');

        $this->actingAs($admin, 'admin')
            ->withSession([
                'admin_session_version' => (int) $admin->admin_session_version,
                'admin_mfa.verified_at' => now()->timestamp,
            ])
            ->get(route('admin.content.questions.create'))
            ->assertOk()
            ->assertSeeText('Syllabus topics');
    }

    public function test_admin_password_sign_in_requires_totp_enrollment_and_one_time_recovery_codes(): void
    {
        $admin = $this->createStaff('administrator');

        $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'secure-admin-password',
        ])->assertRedirect(route('admin.mfa.challenge'));

        $this->assertGuest('admin');
        $challenge = $this->get(route('admin.mfa.challenge'))->assertOk();
        $this->assertStringContainsString('Manual setup key', $challenge->getContent());

        $secret = Crypt::decryptString((string) $this->app['session.store']->get('admin_mfa.pending_secret'));
        $code = app(Google2FA::class)->getCurrentOtp($secret);
        $this->post(route('admin.mfa.complete'), ['code' => $code])
            ->assertRedirect(route('admin.security.recovery-codes'));

        $this->assertAuthenticatedAs($admin, 'admin');
        $admin->refresh();
        $this->assertNotNull($admin->two_factor_enabled_at);
        $this->assertSame(10, count($admin->two_factor_recovery_codes));
        $this->assertSame($secret, Crypt::decryptString((string) DB::table('users')->where('id', $admin->id)->value('two_factor_secret')));
        $this->assertDatabaseHas('audit_logs', [
            'event_type' => 'admin.mfa.enabled',
            'subject_id' => $admin->id,
        ]);

        $codes = $this->app['session.store']->get('admin_mfa.recovery_codes_once');
        $this->assertCount(10, $codes);
        $this->assertContains(hash('sha256', str_replace('-', '', $codes[0])), $admin->two_factor_recovery_codes);
        $this->assertNotContains($codes[0], $admin->two_factor_recovery_codes);
        $this->get(route('admin.security.recovery-codes'))
            ->assertOk()
            ->assertSee($codes[0]);
        $this->post(route('admin.security.recovery-codes.acknowledge'))
            ->assertRedirect(route('admin.dashboard'));
        $this->assertFalse($this->app['session.store']->has('admin_mfa.recovery_codes_once'));
        $this->get(route('admin.security'))->assertOk();
    }

    public function test_admin_login_requires_a_valid_second_factor(): void
    {
        $admin = $this->createStaff('administrator');
        $secret = app(AdminMfaService::class)->generateSecret();
        $admin->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_enabled_at' => now(),
            'two_factor_recovery_codes' => [],
        ])->save();

        $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'secure-admin-password',
        ])->assertRedirect(route('admin.mfa.challenge'));

        $this->post(route('admin.mfa.complete'), ['code' => '000000'])
            ->assertSessionHasErrors('code');
        $this->assertGuest('admin');

        $this->post(route('admin.mfa.complete'), [
            'code' => app(Google2FA::class)->getCurrentOtp($secret),
        ])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin, 'admin');
    }

    public function test_totp_and_recovery_codes_cannot_be_reused(): void
    {
        $admin = $this->createStaff('administrator');
        $service = app(AdminMfaService::class);
        $secret = $service->generateSecret();
        $admin->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_enabled_at' => now(),
            'two_factor_recovery_codes' => [],
        ])->save();

        $otp = app(Google2FA::class)->getCurrentOtp($secret);
        $this->assertSame('totp', $service->verifyAndConsumeCode($admin, $otp));
        $this->assertFalse($service->verifyAndConsumeCode($admin->fresh(), $otp));

        $recoveryCodes = $service->regenerateRecoveryCodes($admin->fresh());
        $this->assertSame('recovery', $service->verifyAndConsumeCode($admin->fresh(), $recoveryCodes[0]));
        $this->assertNull($admin->fresh()->two_factor_secret);
        $this->assertFalse($service->verifyAndConsumeCode($admin->fresh(), $recoveryCodes[0]));
    }

    public function test_recovery_code_sign_in_requires_authenticator_reenrollment(): void
    {
        $admin = $this->createStaff('administrator');
        $service = app(AdminMfaService::class);
        $secret = $service->generateSecret();
        $admin->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_enabled_at' => now(),
            'two_factor_recovery_codes' => [],
        ])->save();
        $recoveryCode = $service->regenerateRecoveryCodes($admin)[0];

        $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'secure-admin-password',
        ])->assertRedirect(route('admin.mfa.challenge'));

        $this->post(route('admin.mfa.complete'), ['code' => $recoveryCode])
            ->assertRedirect(route('admin.mfa.challenge'));
        $this->assertGuest('admin');
        $this->assertNull($admin->fresh()->two_factor_secret);

        $this->get(route('admin.mfa.challenge'))->assertOk()->assertSee('Recovery code accepted');
        $newSecret = Crypt::decryptString((string) $this->app['session.store']->get('admin_mfa.pending_secret'));
        $this->post(route('admin.mfa.complete'), [
            'code' => app(Google2FA::class)->getCurrentOtp($newSecret),
        ])->assertRedirect(route('admin.security.recovery-codes'));

        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertNotSame($secret, $admin->fresh()->two_factor_secret);
    }

    public function test_staff_role_changes_are_reasoned_audited_and_revoke_old_sessions(): void
    {
        $admin = $this->createStaff('administrator');
        $staff = User::query()->create([
            'name' => 'Editor',
            'email' => 'editor@example.test',
            'password' => 'secure-staff-password',
            'status' => 'active',
        ]);
        $staff->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($admin, 'admin')
            ->withSession([
                'admin_session_version' => 0,
                'admin_mfa.verified_at' => now()->timestamp,
            ])
            ->get(route('admin.staff.index'))
            ->assertOk()
            ->assertSee('Staff access');

        $response = $this->post(route('admin.staff.access.update', $staff), [
            'role' => 'content_editor',
            'reason' => 'Approved by the content lead.',
        ]);

        $response->assertRedirect();
        $staff->refresh();
        $this->assertTrue($staff->hasRole('content_editor'));
        $this->assertSame(1, (int) $staff->admin_session_version);
        $this->get(route('admin.staff.index', ['email' => $staff->email]))
            ->assertOk()
            ->assertSee($staff->email)
            ->assertSee('Content editor');
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'event_type' => 'admin.staff_access.changed',
            'subject_id' => $staff->id,
        ]);
        $audit = AuditLog::query()->where('event_type', 'admin.staff_access.changed')->firstOrFail();
        $this->assertSame('Approved by the content lead.', $audit->metadata['reason']);
    }

    public function test_staff_role_management_cannot_grant_or_modify_full_administrator_access(): void
    {
        $admin = $this->createStaff('administrator');
        $targetAdmin = $this->createStaff('administrator', 'other-admin@example.test');

        $this->actingAs($admin, 'admin')
            ->withSession([
                'admin_session_version' => 0,
                'admin_mfa.verified_at' => now()->timestamp,
            ])
            ->post(route('admin.staff.access.update', $targetAdmin), [
                'role' => 'content_editor',
                'reason' => 'Attempted role change.',
            ])
            ->assertSessionHasErrors('role');

        $this->assertTrue($targetAdmin->fresh()->hasRole('administrator'));
        $this->assertFalse($targetAdmin->fresh()->hasRole('content_editor'));
    }

    public function test_admin_session_version_mismatch_revokes_the_session(): void
    {
        $admin = $this->createStaff('administrator');
        $admin->forceFill(['admin_session_version' => 1])->save();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_session_version' => 0])
            ->get(route('admin.security'))
            ->assertRedirect(route('admin.login'));

        $this->assertGuest('admin');
    }

    public function test_sensitive_admin_action_requires_recent_totp_and_returns_to_its_form(): void
    {
        $admin = $this->createStaff('administrator');
        $staff = User::query()->create([
            'name' => 'Editor',
            'email' => 'editor@example.test',
            'password' => 'secure-staff-password',
            'status' => 'active',
        ]);
        $staff->forceFill(['email_verified_at' => now()])->save();
        $secret = app(AdminMfaService::class)->generateSecret();
        $admin->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_enabled_at' => now(),
            'two_factor_recovery_codes' => [],
        ])->save();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_session_version' => 0])
            ->from(route('admin.staff.index'))
            ->post(route('admin.staff.access.update', $staff), [
                'role' => 'content_editor',
                'reason' => 'Approved by the content lead.',
            ])
            ->assertRedirect(route('admin.security.step-up'));

        $this->assertFalse($staff->fresh()->hasRole('content_editor'));
        $this->get(route('admin.security.step-up'))->assertOk();
        $this->post(route('admin.security.step-up.verify'), [
            'code' => app(Google2FA::class)->getCurrentOtp($secret),
        ])->assertRedirect(route('admin.staff.index'));

        $this->assertSame(now()->timestamp, $this->app['session.store']->get('admin_mfa.verified_at'));
        $this->post(route('admin.staff.access.update', $staff), [
            'role' => 'content_editor',
            'reason' => 'Approved by the content lead.',
        ])->assertRedirect();
        $this->assertTrue($staff->fresh()->hasRole('content_editor'));
    }

    public function test_expired_admin_mfa_step_up_is_required_again(): void
    {
        $admin = $this->createStaff('administrator');
        $admin->forceFill([
            'two_factor_secret' => app(AdminMfaService::class)->generateSecret(),
            'two_factor_enabled_at' => now(),
        ])->save();

        $this->actingAs($admin, 'admin')
            ->withSession([
                'admin_session_version' => 0,
                'admin_mfa.verified_at' => now()->subSeconds(601)->timestamp,
            ])
            ->from(route('admin.ai-credits.index'))
            ->post(route('admin.ai-credits.store'), [])
            ->assertRedirect(route('admin.security.step-up'));
    }

    private function createStaff(string $roleName, string $email = 'admin@example.test'): User
    {
        $user = User::query()->create([
            'name' => 'Admin User',
            'email' => $email,
            'password' => 'secure-admin-password',
            'status' => 'active',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $role = Role::query()->where('name', $roleName)->firstOrFail();
        $user->roles()->attach($role);

        return $user;
    }
}
