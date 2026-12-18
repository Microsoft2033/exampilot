<?php

namespace App\Services\Billing;

use Illuminate\Support\Facades\Http;
use RuntimeException;

final class PaystackGateway
{
    public function initialize(array $payload): array
    {
        return $this->request('post', '/transaction/initialize', $payload);
    }

    public function verify(string $reference): array
    {
        return $this->request('get', '/transaction/verify/'.rawurlencode($reference));
    }

    public function refund(string $reference, ?int $amountMinor = null, ?string $reason = null): array
    {
        $payload = ['transaction' => $reference];
        if ($amountMinor !== null) {
            $payload['amount'] = $amountMinor;
        }
        if (is_string($reason) && trim($reason) !== '') {
            $payload['reason'] = trim($reason);
        }
        return $this->request('post', '/refund', $payload);
    }

    public function hasValidSignature(string $rawPayload, ?string $signature): bool
    {
        $secret = (string) config('services.paystack.secret_key');
        if ($secret === '' || $signature === null || $signature === '') return false;
        return hash_equals(hash_hmac('sha512', $rawPayload, $secret), $signature);
    }

    private function request(string $method, string $path, array $payload = []): array
    {
        $secret = (string) config('services.paystack.secret_key');
        if ($secret === '') throw new RuntimeException('Paystack is not configured.');
        $baseUrl = rtrim((string) config('services.paystack.base_url'), '/');
        if (parse_url($baseUrl, PHP_URL_SCHEME) !== 'https' || parse_url($baseUrl, PHP_URL_HOST) !== 'api.paystack.co') {
            throw new RuntimeException('Paystack API host configuration is invalid.');
        }
        $url = $baseUrl.$path;
        $request = Http::acceptJson()->asJson()->withToken($secret)->timeout((int) config('services.paystack.timeout', 15));
        $response = $method === 'post' ? $request->post($url, $payload) : $request->get($url);
        $response->throw();
        $body = $response->json();
        if (! is_array($body) || ($body['status'] ?? false) !== true || ! is_array($body['data'] ?? null)) {
            throw new RuntimeException('Paystack returned an invalid response.');
        }
        return $body['data'];
    }
}
