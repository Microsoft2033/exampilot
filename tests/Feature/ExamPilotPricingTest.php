<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\CreditAccount;
use App\Models\CreditLedgerEntry;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserEntitlement;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\PaymentService;
use Database\Seeders\ContentPermissionsSeeder;
use Database\Seeders\ExamPilotPricingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExamPilotPricingTest extends TestCase
{
    use RefreshDatabase;

    public function test_pricing_seeder_creates_study_passes_and_ai_credit_packs_idempotently(): void
    {
        $this->seed(ExamPilotPricingSeeder::class);
        $this->seed(ExamPilotPricingSeeder::class);

        $this->assertDatabaseCount('products', 5);
        $this->assertOffer('study-pass-monthly', 'subscription', 1500, 'month', 1, 'mock_exams', null);
        $this->assertOffer('study-pass-quarterly', 'subscription', 3500, 'month', 3, 'mock_exams', null);
        $this->assertOffer('ai-credits-100', 'credit_pack', 500, null, null, 'ai.credits', ['credits' => 100]);
        $this->assertOffer('ai-credits-300', 'credit_pack', 1200, null, null, 'ai.credits', ['credits' => 300]);
        $this->assertOffer('ai-credits-1000', 'credit_pack', 3500, null, null, 'ai.credits', ['credits' => 1000]);
    }

    public function test_admin_price_edit_creates_a_replacement_when_an_order_uses_the_old_price(): void
    {
        $this->seed(ContentPermissionsSeeder::class);
        $this->seed(ExamPilotPricingSeeder::class);
        $price = ProductPrice::query()->whereHas('product', fn ($query) => $query->where('code', 'study-pass-monthly'))->firstOrFail();
        $buyer = $this->createUser('buyer@example.test');
        $order = Order::query()->create([
            'user_id' => $buyer->id,
            'status' => 'pending',
            'currency' => 'NGN',
            'subtotal' => 1500,
            'discount_total' => 0,
            'tax_total' => 0,
            'total' => 1500,
            'idempotency_key' => 'existing-monthly-order',
        ]);
        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_id' => $price->product_id,
            'price_id' => $price->id,
            'product_name_snapshot' => 'Study Pass — Monthly',
            'quantity' => 1,
            'unit_amount' => 1500,
            'line_total' => 1500,
            'entitlements_snapshot' => ['mock_exams' => null],
        ]);
        $admin = $this->createAdmin();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_session_version' => (int) $admin->admin_session_version])
            ->get(route('admin.billing.catalog'))
            ->assertOk()
            ->assertSee('Edit price')
            ->assertSee('Study Pass — Monthly');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_session_version' => (int) $admin->admin_session_version])
            ->put(route('admin.billing.products.prices.update', [$price->product_id, $price]), [
                'amount' => 2000,
                'billing_interval' => 'month',
                'interval_count' => 1,
            ])
            ->assertRedirect(route('admin.billing.catalog'))
            ->assertSessionHas('success');

        $price->refresh();
        $this->assertSame('1500.00', $price->amount);
        $this->assertFalse($price->is_active);
        $this->assertNotNull($price->effective_until);
        $this->assertSame(1500.0, (float) $order->items()->firstOrFail()->price->amount);
        $this->assertDatabaseHas('prices', [
            'product_id' => $price->product_id,
            'amount' => 2000,
            'billing_interval' => 'month',
            'interval_count' => 1,
            'is_active' => true,
        ]);

        $this->seed(ExamPilotPricingSeeder::class);
        $updatedPrice = ProductPrice::query()->where('product_id', $price->product_id)->where('is_active', true)->firstOrFail();
        $this->assertSame(2000.0, (float) $updatedPrice->amount);
        $this->assertDatabaseHas('prices', [
            'id' => $updatedPrice->id,
            'amount' => 2000,
            'is_active' => true,
        ]);
    }

    public function test_student_billing_page_lists_the_seeded_offers_and_prices(): void
    {
        $this->seed(ExamPilotPricingSeeder::class);
        $student = $this->createUser('student-pricing@example.test');
        $studentRole = Role::query()->firstOrCreate(['name' => 'student'], ['label' => 'Student']);
        $student->roles()->attach($studentRole);

        $this->actingAs($student)
            ->get(route('billing.entitlements'))
            ->assertOk()
            ->assertSeeText('Study Pass — Monthly')
            ->assertSeeText('Study Pass — 3 Months')
            ->assertSeeText('AI Credits — 100')
            ->assertSeeText('AI Credits — 300')
            ->assertSeeText('AI Credits — 1,000')
            ->assertSeeText('NGN 1,500.00')
            ->assertSeeText('NGN 3,500.00')
            ->assertSeeText('does not renew automatically');
    }

    public function test_verified_ai_credit_purchase_grants_the_purchased_balance_once(): void
    {
        $this->seed(ExamPilotPricingSeeder::class);
        $student = $this->createUser('ai-credit-buyer@example.test');
        $price = ProductPrice::query()->whereHas('product', fn ($query) => $query->where('code', 'ai-credits-100'))->firstOrFail();
        $this->fakeSuccessfulPaystackTransactions($student, 50000);
        $payments = app(PaymentService::class);

        $payments->checkout($student, $price, 'ai-credit-checkout');
        $payment = Payment::query()->firstOrFail();

        $this->assertTrue($payments->verifyAndFulfill($payment->gateway_reference));
        $this->assertTrue($payments->verifyAndFulfill($payment->gateway_reference));
        $this->assertSame(100, (int) CreditAccount::query()->where('user_id', $student->id)->value('available_credits'));
        $this->assertSame(1, CreditLedgerEntry::query()->where('user_id', $student->id)->where('entry_type', 'grant')->count());
    }

    public function test_verified_study_pass_grants_mock_exam_access_without_auto_renewal(): void
    {
        $this->seed(ExamPilotPricingSeeder::class);
        $student = $this->createUser('study-pass-buyer@example.test');
        $price = ProductPrice::query()->whereHas('product', fn ($query) => $query->where('code', 'study-pass-monthly'))->firstOrFail();
        $this->fakeSuccessfulPaystackTransactions($student, 150000);
        $startedAt = now()->startOfSecond();
        $this->travelTo($startedAt);
        $payments = app(PaymentService::class);

        $payments->checkout($student, $price, 'study-pass-checkout');
        $payment = Payment::query()->firstOrFail();
        $this->assertTrue($payments->verifyAndFulfill($payment->gateway_reference));

        $subscription = Subscription::query()->where('user_id', $student->id)->firstOrFail();
        $this->assertFalse($subscription->auto_renew);
        $this->assertSame($startedAt->copy()->addMonth()->timestamp, $subscription->ends_at->timestamp);
        $this->assertDatabaseHas('user_entitlements', [
            'user_id' => $student->id,
            'entitlement_key' => 'mock_exams',
            'source_type' => 'subscription',
            'ends_at' => $subscription->ends_at,
        ]);
        $this->assertTrue(app(EntitlementService::class)->allows($student, 'mock_exams'));
    }

    private function assertOffer(
        string $code,
        string $type,
        int $amount,
        ?string $interval,
        ?int $intervalCount,
        string $entitlement,
        ?array $value,
    ): void {
        $product = Product::query()->where('code', $code)->firstOrFail();
        $this->assertSame($type, $product->product_type);
        $this->assertSame('active', $product->status);
        $this->assertSame($entitlement, $product->entitlements()->firstOrFail()->entitlement_key);
        $this->assertSame($value, $product->entitlements()->firstOrFail()->value);
        $this->assertDatabaseHas('prices', [
            'product_id' => $product->id,
            'currency' => 'NGN',
            'amount' => $amount,
            'billing_interval' => $interval,
            'interval_count' => $intervalCount,
            'is_active' => true,
        ]);
    }

    private function createUser(string $email): User
    {
        $user = User::query()->create([
            'name' => 'Pricing Test User',
            'email' => $email,
            'password' => 'test-password',
            'status' => 'active',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    private function createAdmin(): User
    {
        $admin = $this->createUser('pricing-admin@example.test');
        $admin->roles()->attach(Role::query()->where('name', 'administrator')->firstOrFail());

        return $admin;
    }

    private function fakeSuccessfulPaystackTransactions(User $student, int $amount): void
    {
        config(['services.paystack.secret_key' => 'sk_test_exampilot', 'services.paystack.mode' => 'test']);
        Http::fake([
            'https://api.paystack.co/transaction/initialize' => fn ($request) => Http::response([
                'status' => true,
                'data' => ['authorization_url' => 'https://checkout.paystack.com/test', 'reference' => $request['reference']],
            ]),
            'https://api.paystack.co/transaction/verify/*' => fn ($request) => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'reference' => basename(parse_url($request->url(), PHP_URL_PATH)),
                    'amount' => $amount,
                    'currency' => 'NGN',
                    'domain' => 'test',
                    'customer' => ['email' => $student->email],
                ],
            ]),
        ]);
    }
}
