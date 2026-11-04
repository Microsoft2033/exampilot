<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserEntitlement;
use App\Models\Role;
use App\Services\Billing\EntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EntitlementServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_active_entitlements_within_their_time_window_grant_access(): void
    {
        $user = $this->user('entitled@example.test');
        UserEntitlement::query()->create(['user_id' => $user->id, 'entitlement_key' => 'mock_exams.access', 'value' => ['attempts' => 12], 'source_type' => 'promotion', 'status' => 'active', 'starts_at' => now()->subMinute(), 'ends_at' => now()->addDay()]);
        UserEntitlement::query()->create(['user_id' => $user->id, 'entitlement_key' => 'future.feature', 'source_type' => 'promotion', 'status' => 'active', 'starts_at' => now()->addDay()]);
        UserEntitlement::query()->create(['user_id' => $user->id, 'entitlement_key' => 'expired.feature', 'source_type' => 'order', 'status' => 'active', 'ends_at' => now()->subSecond()]);
        UserEntitlement::query()->create(['user_id' => $user->id, 'entitlement_key' => 'revoked.feature', 'source_type' => 'admin', 'status' => 'revoked']);

        $service = app(EntitlementService::class);
        $this->assertTrue($service->allows($user, 'mock_exams.access'));
        $this->assertSame(['attempts' => 12], $service->value($user, 'mock_exams.access'));
        $this->assertFalse($service->allows($user, 'future.feature'));
        $this->assertFalse($service->allows($user, 'expired.feature'));
        $this->assertFalse($service->allows($user, 'revoked.feature'));
    }

    public function test_entitlement_for_one_student_never_grants_access_to_another(): void
    {
        $owner = $this->user('owner-billing@example.test');
        $other = $this->user('other-billing@example.test');
        UserEntitlement::query()->create(['user_id' => $owner->id, 'entitlement_key' => 'resources.download', 'source_type' => 'order', 'status' => 'active']);

        $service = app(EntitlementService::class);
        $this->assertTrue($service->allows($owner, 'resources.download'));
        $this->assertFalse($service->allows($other, 'resources.download'));
    }

    public function test_student_can_review_their_current_access(): void
    {
        $user = $this->user('access-page@example.test');
        $user->forceFill(['email_verified_at' => now()])->save();
        UserEntitlement::query()->create(['user_id' => $user->id, 'entitlement_key' => 'mock_exams.access', 'source_type' => 'subscription', 'status' => 'active', 'ends_at' => now()->addDays(3)]);

        $this->actingAs($user)->get(route('billing.entitlements'))
            ->assertOk()
            ->assertSee('Subscriptions and access')
            ->assertSee('Mock Exams · Access')
            ->assertSee('Subscription');
    }

    private function user(string $email): User
    {
        $user = User::query()->create(['name' => 'Billing Student', 'email' => $email, 'password' => 'test-password', 'status' => 'active']);
        $studentRole = Role::query()->firstOrCreate(
            ['name' => 'student'],
            ['label' => 'Student', 'is_system' => true],
        );
        $user->roles()->syncWithoutDetaching([$studentRole->id]);

        return $user;
    }
}
