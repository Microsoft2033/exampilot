<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Live ALOC diagnostic probe. Skipped by default so the suite stays green;
 * run explicitly with ALOC_LIVE_PROBE=1 when diagnosing the live provider,
 * as it performs real HTTP requests with the configured server-side key.
 */
class AlocLiveProbeTest extends TestCase
{
    public function test_probe_live_aloc_questions_endpoint(): void
    {
        if (getenv('ALOC_LIVE_PROBE') !== '1') {
            $this->markTestSkipped('Set ALOC_LIVE_PROBE=1 to hit the live ALOC endpoint.');
        }

        $base = rtrim((string) config('past_questions.providers.aloc.base_url'), '/');
        $key = (string) config('past_questions.providers.aloc.api_key');
        $enabled = (bool) config('past_questions.providers.aloc.enabled');
        $rights = (bool) config('past_questions.providers.aloc.rights_approved');

        if ($base === '' || $key === '') {
            $this->fail('Probe: ALOC base URL or API key is not configured.');
        }

        $response = Http::baseUrl($base)->acceptJson()
            ->withHeader('X-API-Key', $key)
            ->timeout(25)
            ->get('/questions', ['examType' => 'jamb', 'subject' => 'Mathematics', 'limit' => 2]);

        $body = substr((string) $response->body(), 0, 1200);
        $payload = $response->json();
        $shape = is_array($payload) ? implode(',', array_keys($payload)) : get_debug_type($payload);
        $firstKeys = '';
        if (is_array($payload) && isset($payload['data']) && is_array($payload['data']) && isset($payload['data'][0]) && is_array($payload['data'][0])) {
            $firstKeys = implode(',', array_keys($payload['data'][0]));
        }
        $dataCount = is_array($payload) && isset($payload['data']) && is_array($payload['data']) ? count($payload['data']) : -1;

        $this->fail(
            'Probe: enabled='.var_export($enabled, true)
            .' rights='.var_export($rights, true)
            ." base={$base} status={$response->status()}"
            ." topLevelKeys=[{$shape}] dataCount={$dataCount} firstItemKeys=[{$firstKeys}]"
            ." body={$body}"
        );
    }
}
