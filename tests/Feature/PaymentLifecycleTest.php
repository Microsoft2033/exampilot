<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductEntitlement;
use App\Models\ProductPrice;
use App\Models\User;
use App\Models\UserEntitlement;
use App\Http\Controllers\BillingController;
use App\Services\Billing\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.paystack.secret_key' => 'sk_test_exampilot', 'services.paystack.mode' => 'test']);
    }

    public function test_checkout_uses_server_price_and_persists_a_pending_order(): void
    {
        $user = $this->user('checkout@example.test');
        $price = $this->productAndPrice();
        Http::fake(['https://api.paystack.co/transaction/initialize' => fn ($request) => Http::response([
            'status' => true,
            'data' => ['authorization_url' => 'https://checkout.paystack.com/session-code', 'reference' => $request['reference']],
        ])]);
        $response = app(PaymentService::class)->checkout($user, $price, 'checkout-key-0001');

        $this->assertStringStartsWith('https://checkout.paystack.com/', $response);
        $payment = Payment::query()->firstOrFail();
        $this->assertDatabaseHas('orders', ['id' => $payment->order_id, 'status' => 'pending', 'total' => '1500.00']);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'amount' => '1500.00', 'currency' => 'NGN', 'status' => 'pending']);
        Http::assertSent(fn ($request) => $request->url() === 'https://api.paystack.co/transaction/initialize'
            && $request['amount'] === '150000' && $request['currency'] === 'NGN'
            && $request['email'] === 'checkout@example.test' && $request->hasHeader('Authorization', 'Bearer sk_test_exampilot'));
    }

    public function test_checkout_rejects_redirect_urls_outside_the_paystack_allowlist(): void
    {
        $user = $this->user('redirect-check@example.test');
        $price = $this->productAndPrice();
        $idempotencyKey = (string) Str::uuid();
        Http::fake(['https://api.paystack.co/transaction/initialize' => fn ($request) => Http::response([
            'status' => true,
            'data' => ['authorization_url' => 'https://checkout.paystack.com/session-code', 'reference' => $request['reference']],
        ])]);
        $payments = app(PaymentService::class);
        $payments->checkout($user, $price, $idempotencyKey);
        $payment = Payment::query()->firstOrFail();
        $payment->forceFill(['metadata' => [
            'order_item_id' => $payment->metadata['order_item_id'],
            'authorization_url' => 'https://attacker.example/phishing',
        ]])->save();
        $request = Request::create('/billing/checkout', 'POST', [
            'price_id' => $price->id,
            'idempotency_key' => $idempotencyKey,
        ]);
        $request->setUserResolver(static fn (): User => $user);

        $response = app(BillingController::class)->checkout($request, $payments);

        $this->assertSame(route('billing.entitlements'), $response->getTargetUrl());
    }

    public function test_server_verified_payment_grants_snapshotted_access_once(): void
    {
        $user = $this->user('paid@example.test');
        $price = $this->productAndPrice();
        Http::fake([
            'https://api.paystack.co/transaction/initialize' => fn ($request) => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/once', 'reference' => $request['reference']]]),
            'https://api.paystack.co/transaction/verify/*' => fn ($request) => Http::response(['status' => true, 'data' => $this->verifiedTransaction($user, 150000, basename(parse_url($request->url(), PHP_URL_PATH)))]),
        ]);
        $service = app(PaymentService::class);
        $service->checkout($user, $price, 'checkout-key-0002');
        $payment = Payment::query()->firstOrFail();

        $this->assertTrue($service->verifyAndFulfill($payment->gateway_reference));
        $this->assertTrue($service->verifyAndFulfill($payment->gateway_reference));
        $this->assertSame('paid', $payment->order->fresh()->status);
        $this->assertSame('successful', $payment->fresh()->status);
        $this->assertSame(1, UserEntitlement::query()->where('user_id', $user->id)->where('entitlement_key', 'mock_exams.access')->count());
        Http::assertSentCount(2); // One initialization and one verification; the replay is idempotent.
    }

    public function test_amount_mismatch_never_grants_entitlement(): void
    {
        $user = $this->user('mismatch@example.test');
        $price = $this->productAndPrice();
        Http::fake([
            'https://api.paystack.co/transaction/initialize' => fn ($request) => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/mismatch', 'reference' => $request['reference']]]),
            'https://api.paystack.co/transaction/verify/*' => fn ($request) => Http::response(['status' => true, 'data' => $this->verifiedTransaction($user, 1, basename(parse_url($request->url(), PHP_URL_PATH)))]),
        ]);
        $service = app(PaymentService::class);
        $service->checkout($user, $price, 'checkout-key-0003');
        $payment = Payment::query()->firstOrFail();

        $this->assertFalse($service->verifyAndFulfill($payment->gateway_reference));
        $this->assertSame('failed', $payment->fresh()->status);
        $this->assertSame('amount_mismatch', $payment->fresh()->failure_code);
        $this->assertDatabaseMissing('user_entitlements', ['user_id' => $user->id]);
    }

    public function test_scheduled_reconciliation_fulfills_an_unconfirmed_browser_return(): void
    {
        $user = $this->user('reconcile@example.test');
        $price = $this->productAndPrice();
        Http::fake(['https://api.paystack.co/transaction/initialize' => fn ($request) => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/reconcile', 'reference' => $request['reference']]])]);
        $service = app(PaymentService::class);
        $service->checkout($user, $price, 'checkout-key-reconcile');
        $payment = Payment::query()->firstOrFail();
        $this->travel(11)->minutes();
        Http::fake(['https://api.paystack.co/transaction/verify/*' => fn ($request) => Http::response(['status' => true, 'data' => $this->verifiedTransaction($user, 150000, basename(parse_url($request->url(), PHP_URL_PATH)))] )]);

        $this->assertSame(1, $service->reconcilePending());
        $this->assertSame('successful', $payment->fresh()->status);
        $this->assertSame(1, UserEntitlement::query()->where('user_id', $user->id)->count());
    }

    public function test_signed_webhook_is_idempotent_and_invalid_signature_is_rejected(): void
    {
        $user = $this->user('webhook@example.test');
        $price = $this->productAndPrice();
        Http::fake([
            'https://api.paystack.co/transaction/initialize' => fn ($request) => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/webhook', 'reference' => $request['reference']]]),
            'https://api.paystack.co/transaction/verify/*' => fn ($request) => Http::response(['status' => true, 'data' => $this->verifiedTransaction($user, 150000, basename(parse_url($request->url(), PHP_URL_PATH)))]),
        ]);
        $service = app(PaymentService::class);
        $service->checkout($user, $price, 'checkout-key-0004');
        $payment = Payment::query()->firstOrFail();
        $raw = json_encode(['event' => 'charge.success', 'data' => ['id' => 123456, 'reference' => $payment->gateway_reference]], JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha512', $raw, 'sk_test_exampilot');

        $this->call('POST', route('billing.paystack.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => 'invalid'], $raw)->assertUnauthorized();
        $this->assertDatabaseCount('payment_webhook_events', 0);
        $this->call('POST', route('billing.paystack.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => $signature], $raw)->assertOk();
        $this->call('POST', route('billing.paystack.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => $signature], $raw)->assertOk();
        $this->assertDatabaseCount('payment_webhook_events', 1);
        $this->assertSame(1, UserEntitlement::query()->where('user_id', $user->id)->count());
    }

    public function test_delayed_provider_verification_retries_the_webhook_then_fulfills_once(): void
    {
        $user = $this->user('delayed@example.test');
        $price = $this->productAndPrice();
        Http::fake([
            'https://api.paystack.co/transaction/initialize' => fn ($request) => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/delayed', 'reference' => $request['reference']]]),
        ]);
        $service = app(PaymentService::class);
        $service->checkout($user, $price, 'checkout-key-delayed');
        $payment = Payment::query()->firstOrFail();
        $reference = $payment->gateway_reference;
        Http::fake(['https://api.paystack.co/transaction/verify/*' => Http::sequence()
            ->push(['status' => true, 'data' => ['status' => 'pending', 'reference' => $reference, 'amount' => 150000, 'currency' => 'NGN', 'domain' => 'test', 'customer' => ['email' => $user->email]]])
            ->push(['status' => true, 'data' => $this->verifiedTransaction($user, 150000, $reference)])]);
        $raw = json_encode(['event' => 'charge.success', 'data' => ['id' => 765432, 'reference' => $reference]], JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha512', $raw, 'sk_test_exampilot');
        $server = fn () => $this->call('POST', route('billing.paystack.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => $signature], $raw);

        $server()->assertStatus(503);
        $this->assertDatabaseHas('payment_webhook_events', ['processing_status' => 'failed']);
        $server()->assertOk();
        $server()->assertOk();
        $this->assertDatabaseCount('payment_webhook_events', 1);
        $this->assertSame(1, UserEntitlement::query()->where('user_id', $user->id)->count());
    }

    private function user(string $email): User
    {
        return User::query()->create(['name' => 'Payment Student', 'email' => $email, 'password' => 'test-password', 'status' => 'active']);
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
}
