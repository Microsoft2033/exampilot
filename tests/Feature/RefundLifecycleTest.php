<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductEntitlement;
use App\Models\ProductPrice;
use App\Models\User;
use App\Models\UserEntitlement;
use App\Services\Billing\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RefundLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.paystack.secret_key' => 'sk_test_exampilot', 'services.paystack.mode' => 'test']);
    }

    private function user(string $email): User
    {
        return User::query()->create(['name' => 'Payment Student', 'email' => $email, 'password' => 'test-password', 'status' => 'active']);
    }

    private function admin(): User
    {
        return User::query()->create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'test-password', 'status' => 'active']);
    }

    private function productAndPrice(): ProductPrice
    {
        $product = Product::query()->create(['code' => 'mock-access', 'name' => 'Mock Exam Access', 'product_type' => 'one_time_access', 'status' => 'active']);
        ProductEntitlement::query()->create(['product_id' => $product->id, 'entitlement_key' => 'mock_exams.access', 'value' => ['attempts' => 5]]);
        return ProductPrice::query()->create(['product_id' => $product->id, 'currency' => 'NGN', 'amount' => '1500.00', 'is_active' => true, 'effective_from' => now()->subDay()]);
    }

    private function verifiedTransaction(User $user, int $amount, string $reference): array
    {
        return ['status' => 'success', 'reference' => $reference, 'amount' => $amount, 'currency' => 'NGN', 'domain' => 'test', 'customer' => ['email' => $user->email]];
    }

    public function test_refund_processes_and_revokes_entitlement(): void
    {
        $user = $this->user('refund@example.test');
        $price = $this->productAndPrice();
        Http::fake([
            'https://api.paystack.co/transaction/initialize' => fn ($request) => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/refund', 'reference' => $request['reference']]]),
            'https://api.paystack.co/transaction/verify/*' => fn ($request) => Http::response(['status' => true, 'data' => $this->verifiedTransaction($user, 150000, basename(parse_url($request->url(), PHP_URL_PATH)))]),
            'https://api.paystack.co/refund' => Http::response(['status' => true, 'data' => ['reference' => 'rf-001', 'status' => 'processed']]),
        ]);
        $service = app(PaymentService::class);
        $service->checkout($user, $price, 'refund-key-0001');
        $payment = Payment::query()->firstOrFail();
        $service->verifyAndFulfill($payment->gateway_reference);

        $admin = $this->admin();
        $processed = $service->refund($payment->fresh(), null, 'Customer requested refund', $admin);

        $this->assertTrue($processed);
        $this->assertSame('refunded', $payment->fresh()->status);
        $this->assertSame('successful', $payment->fresh()->refund_status);
        $this->assertSame(0, UserEntitlement::query()->where('user_id', $user->id)->where('status', 'active')->count());
    }
}