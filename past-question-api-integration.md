# ExamPilot — ALOC Past Question API Integration

**Status:** ALOC serves live past-question search, mock-exam papers, and syllabus outlines to signed-in learners when enabled with approved rights; complete filtered search responses can use an opt-in 48-hour database cache where the provider plan permits it; permanent local-bank imports stay disabled pending rights confirmation
**Goal:** Support multiple approved external examination-content providers through Laravel adapters, alongside ExamPilot's own licensed and authored question bank. ALOC and SdashAPI are the first adapters, not exclusive sources.
**Stack:** Laravel, PHP, MySQL, Laravel HTTP client, queues and scheduled jobs.

> **Rights warning:** An API key is technical access, not automatically permission to store, redistribute, download offline, or process content with AI. Obtain written confirmation of the rights for each intended use before production imports.

## 1. Decision

ALOC Station and SdashAPI are implemented as external question API adapters. Laravel calls each provider through its server-side adapter and normalizes responses into shared ExamPilot DTOs. The provider registry can search enabled providers independently, preserving each provider's cursor and reporting a provider failure without discarding other providers' results. ALOC uses opaque cursor pagination; SdashAPI V1 returns an object for a one-question response or an array for a batch and does not document pagination. Add a new adapter and provider configuration for every additional API; do not put provider-specific HTTP or rights assumptions in the shared question workflow. Both adapters remain disabled by default until credentials, plan access, and permitted use are confirmed. Each registry entry also requires `*_RIGHTS_APPROVED=true`; otherwise it stays out of federated searches. The student browser must never call a provider directly or receive its API key.

External API sources and ExamPilot's local question bank are distinct source types. Licensed imports and ExamPilot-authored questions are stored and reviewed in the local bank through the content workflow. API responses remain provider-owned and may be served or cached only as permitted by that provider's current plan and terms. Keep source identity, attribution, and permitted use visible to the application for every question.

Benefits:
- Add or replace API providers without changing the common question DTO or student-facing workflow.
- Search multiple enabled providers and preserve source-specific pagination.
- Combine API results with ExamPilot's rights-cleared local question bank at the application boundary.
- Compare coverage by exam, subject and year.
- Stage only rights-cleared content for local editorial review and publication.
- Keep vendor API keys server-side.
- Track request costs, quotas, failures and data quality.
- Avoid duplicate imports.
- Apply rights checks consistently.
- Support live-only retrieval when a provider does not permit permanent storage.

Never call a vendor API directly from the student browser. Students should access ExamPilot's application layer, which can combine approved local-bank results with provider results while respecting each source's terms.

## 2. Selected provider: ALOC Station

Initial integration uses `GET /questions` at the configured ALOC API base, documented as `https://dev.aloc.com.ng/api/v1`. Send the key using `X-API-Key`. ALOC requires at least one of `subject`, `examType`, or `year`; live responses reject `limit` above 15 with HTTP 400 (observed 2026-11-22) and use opaque cursor pagination. The response envelope includes `data`, `pagination`, and `meta`.

ALOC documentation describes WAEC, JAMB/UTME, NECO, and POST-UTME coverage. This does not establish availability for a particular subject or year; measure coverage with permitted, filtered requests before promising it.

Official references:
- ALOC Questions API: https://www.aloc.com.ng/docs/questions
- ALOC Getting Started: https://www.aloc.com.ng/docs/getting-started
- ALOC Developer Terms: https://www.aloc.com.ng/terms

The docs currently show a `dev.aloc.com.ng` base URL while labeling it as the production base in endpoint documentation. Confirm the correct production URL, account tier, credits, quota, and rights directly with ALOC before enabling live production use.

ALOC's published terms allow operational response caching for up to 48 hours, prohibit bulk cold mirroring and systematic crawling, and require an active paid plan for commercial delivery. The free sandbox is for non-commercial evaluation and requires visible ALOC attribution when serving retrieved questions. Do not persist full question content, publish it, serve it commercially, cache it, send it to AI, or package it offline unless the applicable ALOC plan and written rights permit that specific use. Never use ALOC content to train, fine-tune, distill, evaluate, or benchmark third-party AI models.

ExamPilot can cache a complete, user-requested filtered search response in `past_question_search_caches` for up to 48 hours. The cache key includes provider, exam type, normalized subject, year, country, and request page size; subsequent matching searches reuse the stored questions without another ALOC request. Partial or failed cursor traversals are never cached. This is an operational response cache, not a permanent local-bank import. It is disabled by default and requires both `ALOC_DATABASE_CACHE_ENABLED=true` and `ALOC_DATABASE_CACHE_RIGHTS_APPROVED=true`; set these only while an active paid plan permits server caching. `ALOC_DATABASE_CACHE_HOURS` can lower the retention window but is capped at 48 hours. The scheduled `past-questions:cache:prune` command removes expired records and purges ALOC cache rows when caching rights or the feature flag are disabled. Run the application scheduler once per minute.

## 2.1 Additional adapter: SdashAPI

SdashAPI V1 uses `GET /api/v1/q`, the `AccessToken` header, and `subject`, `type`, `year`, and `limit` filters. One request can return up to 50 questions; when the limit is one, `data` is an object, and for larger batches it is an array. Its V1 endpoint does not document a pagination cursor, so the adapter rejects continuation cursors instead of silently repeating the same questions. The normalized response preserves source name, answer, solution, passage, image URL, exam context, and institution where provided.

Set `SDASHAPI_API_KEY`, `SDASHAPI_ENABLED=true`, and `SDASHAPI_RIGHTS_APPROVED=true` only after confirming the applicable rights for the intended use. SdashAPI's current pricing page describes its free sandbox as testing/development only. Its current terms permit commercial in-app use on eligible paid plans but distinguish that from permanent dataset mirroring; standard plans do not authorize bulk permanent copies, which require a separate dataset licence. Confirm the current plan's rights and limits before enabling student access or local imports.

References: [SdashAPI API documentation](https://sdashapi.com/docs), [pricing](https://sdashapi.com/pricing), and [developer terms](https://sdashapi.com/Terms-of-Service).

### Practice-session integration gate

ALOC documents `POST /assessments/sessions` and `GET /assessments/sessions/{sessionId}/questions` for fixed, two-hour question sets. The documented session-question payload does not include `correctAnswer`, and the assessment guide does not document an answer-submission or scoring endpoint. Therefore, do not present these sessions as graded ExamPilot mock exams until ALOC confirms a supported scoring flow or explicitly permits another answer-key workflow. Do not try to infer answers or silently add a second question lookup that could return a different set. For any eventual session feature, keep the session ID and expiry server-side, use an opaque random seed (no student PII), and handle expiry as a new session rather than retrying a stale one.

## 3. Architecture

```text
Admin import request
      |
      v
PastQuestionImportService
      |
      +-- PastQuestionProvider contract
      |     +-- AlocAdapter (initial configured provider)
      |
      v
Normalize response -> stage batch/items -> validate
      |
      v
Duplicate detection + rights gate + editorial review
      |
      v
Approved ExamPilot question bank
      +-- Practice and mock exams
      +-- AI tutor, only when AI processing is permitted
      +-- Offline packs, only when offline distribution is permitted
```

For live partner-question practice, ExamPilot accepts the answer key returned with a question as the verified answer for scoring and reveals it after submission; this flow does not require manual answer verification. Keep the provider and external question ID in the server-side attempt data for traceability. This policy applies only to the provider-backed practice flow. It does not publish or import those questions into ExamPilot's local bank, whose separate source-rights and editorial workflow remains in force. Provider failure must not break locally stored, permitted questions.

## 4. Suggested Laravel structure

```text
app/
  Contracts/PastQuestionProvider.php
  DataTransferObjects/
    QuestionSearchCriteria.php
    ExternalQuestion.php
    ProviderFetchResult.php
  Exceptions/
    ProviderAuthenticationException.php
    ProviderRateLimitException.php
    ProviderUnavailableException.php
  Providers/PastQuestions/
    AlocAdapter.php
  Services/PastQuestions/
    ProviderRegistry.php
    PastQuestionImportService.php
    QuestionNormalizer.php
    QuestionDuplicateDetector.php
    QuestionRightsGate.php
    CoverageAuditService.php
  Jobs/
    ImportPastQuestionBatch.php
    FetchPastQuestionPage.php
    RecheckProviderCoverage.php
config/past_questions.php
```

Align this with `architecture.md` so we do not create duplicate modules or services.

## 5. Common provider contract and DTOs

### `app/Contracts/PastQuestionProvider.php`

```php
<?php

namespace App\Contracts;

use App\DataTransferObjects\QuestionSearchCriteria;
use App\DataTransferObjects\ProviderFetchResult;

interface PastQuestionProvider
{
    public function key(): string;

    public function search(
        QuestionSearchCriteria $criteria,
        ?string $cursor = null
    ): ProviderFetchResult;

    public function healthCheck(): bool;
}
```

### `QuestionSearchCriteria.php`

```php
<?php

namespace App\DataTransferObjects;

final readonly class QuestionSearchCriteria
{
    public function __construct(
        public ?string $examType = null,
        public ?string $subject = null,
        public ?int $year = null,
        public ?string $country = 'NG',
        public int $limit = 20,
    ) {
        if ($limit < 1 || $limit > 50) {
            throw new \InvalidArgumentException(
                'Limit must be between 1 and 50.'
            );
        }

        if ($year !== null &&
            ($year < 1995 || $year > (int) date('Y') + 1)) {
            throw new \InvalidArgumentException('Invalid year.');
        }

        if (!$examType && !$subject && !$year) {
            throw new \InvalidArgumentException(
                'At least one search filter is required.'
            );
        }
    }
}
```

The 1995 lower bound is ExamPilot's search policy, not a claim that providers have content for every year.

### `ExternalQuestion.php`

```php
<?php

namespace App\DataTransferObjects;

final readonly class ExternalQuestion
{
    /** @param array<string, string> $options */
    public function __construct(
        public string $provider,
        public string $externalId,
        public string $stem,
        public array $options,
        public ?string $correctOption,
        public ?string $explanation,
        public ?string $examType,
        public ?string $subject,
        public ?int $year,
        public ?string $passage = null,
        public ?string $imageUrl = null,
        public array $rawMetadata = [],
    ) {}
}
```

Keep raw metadata minimal, sanitized and within the provider's permitted retention scope.

### `ProviderFetchResult.php`

```php
<?php

namespace App\DataTransferObjects;

final readonly class ProviderFetchResult
{
    /** @param list<ExternalQuestion> $questions */
    public function __construct(
        public array $questions,
        public ?string $nextCursor = null,
        public bool $hasMore = false,
        public ?int $creditsUsed = null,
        public ?int $creditsRemaining = null,
    ) {}
}
```

## 6. Provider registry

```php
<?php

namespace App\Services\PastQuestions;

use App\Contracts\PastQuestionProvider;
use InvalidArgumentException;

final class ProviderRegistry
{
    /** @param iterable<PastQuestionProvider> $providers */
    public function __construct(private iterable $providers) {}

    public function get(string $key): PastQuestionProvider
    {
        foreach ($this->providers as $provider) {
            if ($provider->key() === $key) {
                return $provider;
            }
        }

        throw new InvalidArgumentException(
            "Past-question provider [{$key}] is not configured."
        );
    }
}
```

Register adapters through Laravel's service container. The registry should reject unknown or disabled providers.

## 7. Environment configuration

Add these to `.env.example` (never commit actual keys):

```dotenv
PAST_QUESTION_DEFAULT_PROVIDER=aloc
PAST_QUESTION_IMPORT_ENABLED=false
PAST_QUESTION_HTTP_TIMEOUT=12
PAST_QUESTION_CONNECT_TIMEOUT=4

ALOC_ENABLED=false
ALOC_BASE_URL=https://dev.aloc.com.ng/api/v1
ALOC_API_KEY=

```

The checked-in base URL is for integration development. Confirm ALOC's production URL before production use. Keep ALOC and imports disabled until credentials, plan, commercial display rights, and required data-use rights are confirmed.

### `config/past_questions.php`

```php
<?php

return [
    'default_provider' => env('PAST_QUESTION_DEFAULT_PROVIDER', 'aloc'),
    'import_enabled' => (bool) env('PAST_QUESTION_IMPORT_ENABLED', false),
    'timeout' => (int) env('PAST_QUESTION_HTTP_TIMEOUT', 12),
    'connect_timeout' => (int) env('PAST_QUESTION_CONNECT_TIMEOUT', 4),

    'providers' => [
        'aloc' => [
            'enabled' => (bool) env('ALOC_ENABLED', false),
            'base_url' => env('ALOC_BASE_URL', 'https://dev.aloc.com.ng/api/v1'),
            'api_key' => env('ALOC_API_KEY'),
        ],
    ],
];
```

## 8. HTTP client standards

Every adapter must:
- use Laravel's HTTP client;
- enforce connect and total timeouts;
- require HTTPS in production;
- validate status codes and response schemas;
- map 401/403, 429 and transient 5xx errors to safe domain exceptions;
- retry only transient failures with a small bounded backoff;
- respect `Retry-After` and provider quotas;
- never log authorization headers or API keys;
- record provider, latency, status, request count and quota data;
- temporarily pause a provider after repeated failures.

ALOC request:

```php
use Illuminate\Support\Facades\Http;

$response = Http::baseUrl(config('past_questions.providers.aloc.base_url'))
    ->withHeaders([
        'X-API-Key' => config('past_questions.providers.aloc.api_key'),
        'Accept' => 'application/json',
    ])
    ->connectTimeout(config('past_questions.connect_timeout'))
    ->timeout(config('past_questions.timeout'))
    ->get('/questions', [
        'subject' => $criteria->subject,
        'examType' => $criteria->examType,
        'year' => $criteria->year,
        'limit' => $criteria->limit,
        'cursor' => $cursor,
    ]);

$response->throw();
```

The Laravel `AlocAdapter` implements this request boundary and normalizes the documented response envelope to internal DTOs. It never logs the key or response body. The adapter does not import or persist questions.

## 9. Adapter mapping

### ALOC Station
Documented endpoint: `GET /v1/questions` under its API base URL; authentication uses `X-API-Key`. Documented fields include `text`, `options`, `correctAnswer`, `examType`, `subject`, `year`, optional `section`, and cursor pagination.

Map:
- `id` → `externalId` (keep as a string)
- `text` → `stem`
- `options` → `options`
- `correctAnswer` → `correctOption`
- `examType`, `subject`, `year` → matching fields
- `section` → `passage`
- `pagination.nextCursor` / `hasMore` → pagination fields

Always send a supported filter; do not assume offset pagination.

The response schema is validated before normalization. Option keys are normalised to uppercase; a missing or unmatched correct answer stays null and must not be treated as verified.

## 10. Staging, idempotency and duplicate detection

Suggested tables, only if not already covered in `database.md`:

**`past_question_providers`**
- `id`, unique `key`, `name`, `enabled`
- last health-check time/status
- timestamps

**`provider_import_batches`**
- provider reference/key and initiating admin
- exam/subject/year filters
- status, cursor/progress
- requested/imported/duplicate/rejected counts
- provider credit usage and safe error summary
- start/completion times and timestamps

**`provider_import_items`**
- batch ID, provider key, external question ID
- payload checksum
- only the normalized payload fields permitted to be retained
- validation status/error codes
- local question ID or duplicate candidate ID
- timestamps

Use a unique key on `(provider_key, external_question_id)` where IDs are stable. Calculate a normalized fingerprint of stem/options/exam context to identify cross-provider duplicate candidates. Similarity is a review hint, not proof: repeated concepts can legitimately appear in different exam years.

Validate before staging:
- question stem exists;
- options are well-formed;
- answer key matches one of the question's options;
- year parses correctly;
- image URL is allowed and safe;
- payload size and schema are within limits;
- external ID conflicts are flagged.

Never execute provider-supplied HTML, JavaScript, or markup. Escape content when rendering. If provider terms do not permit retaining the full payload, store only allowed metadata and use a compliant live-review process.

## 11. Rights gate

Create one domain service that checks separate actions:
- `fetch`
- `persist`
- `display`
- `redistribute`
- `download_offline`
- `generate_derivative`
- `ai_process`

Record source, licence/contract reference, permitted actions, territory, term, attribution rules and review date. A provider subscription is not a blanket licence.

If a provider allows live retrieval but not permanent storage, do not import the content into permanent tables. If rights expire or are withdrawn, stop new use and follow the applicable takedown/deletion requirements. Keep an audit record of the action.

## 12. Coverage audit

Build an admin-only matrix:

`provider × exam type × subject × year`

Record:
- last checked time;
- `available`, `empty_response`, `provider_error`, `not_supported`, `rights_not_confirmed` or `rights_restricted`;
- count returned only if provider terms permit storing it;
- credit cost;
- presence of options/answers/explanations;
- sample validation outcome;
- reviewer notes.

Use small, filtered requests and respect provider limits. Do not scrape all filters or bypass anti-scraping controls. Coverage must be measured year by year; do not promise 1995-to-present coverage without evidence.

## 13. Admin endpoints

Illustrative endpoints, to align with the main API specification:
- `GET /api/v1/admin/past-question-providers`
- `POST /api/v1/admin/past-question-providers/{provider}/health-check`
- `POST /api/v1/admin/past-question-imports`
- `GET /api/v1/admin/past-question-imports/{batch}`
- `POST /api/v1/admin/past-question-imports/{batch}/retry`
- `GET /api/v1/admin/past-question-import-items/{item}`
- `POST /api/v1/admin/past-question-import-items/{item}/approve`
- `POST /api/v1/admin/past-question-import-items/{item}/reject`
- `GET /api/v1/admin/past-question-coverage`

Require dedicated permissions, validation, bounded import limits, queued execution, per-admin rate limits and audit events. Never return provider secrets. Large imports must not run inside a browser request.

## 14. Queue, retries and costs

Suggested jobs:
- `ImportPastQuestionBatch`
- `FetchPastQuestionPage`
- `ValidateImportedQuestion`
- `RunCoverageAudit`

Persist progress after each page. Use bounded retries with backoff for transient failures only. Pause on low quota or budget threshold. Do not automatically retry authentication, rights or invalid-filter failures. Make batches resumable and idempotent.

Record provider, operation, latency, HTTP status, result count, quota usage, retry count, and batch ID. Never log API keys or unnecessary full question content.

Shared hosting may not support persistent queue workers. Verify the host's scheduler/cron support or use a supported queue service; do not run large imports synchronously.

## 15. Security requirements

- Store keys in environment variables or a secrets manager.
- Admin-only access for import/provider management.
- Validate all vendor responses as untrusted input.
- Prevent SSRF: never accept arbitrary provider URLs from an admin form or user.
- For images, allow only configured hosts, require HTTPS, validate MIME/size, and process safely.
- Escape question and option text in the UI.
- Do not send content to an AI provider unless `ai_process` is permitted.
- Apply retention rules to staging/raw response data.
- Use transactions to create a question and its options/answer records atomically.
- Rate-limit management endpoints and audit sensitive actions.

## 16. Testing plan

### Adapter tests
Use sanitized fixtures; unit tests must not call live vendors.
- ALOC cursor responses map correctly.
- Unknown schemas fail safely.
- Missing answers, malformed options and invalid years are flagged.
- 401, 403, 429 and 5xx responses map to expected exceptions.
- Keys never appear in logs/errors.

### Import tests
- Re-running a batch creates no duplicates.
- Changed content under the same external ID creates a review conflict.
- Similar cross-provider questions are flagged, not silently merged.
- Rights-pending content cannot be published, downloaded or sent to AI.
- Failed transactions leave no partial question/options.
- Batch counts/progress remain correct after retries.

### Laravel integration tests
Use `Http::fake()` for request headers, query parameters, timeout/error handling and response mapping. Test admin authorization, queue retries, quota-stop behavior and idempotency. Perform live smoke tests only after rights and credentials are approved, and fetch a small sample that is not automatically published.

## 17. ALOC integration readiness checklist

| Criterion | Weight | Evidence |
|---|---:|---|
| Commercial display and storage rights | Mandatory pass | Written confirmation |
| AI processing rights | Mandatory for AI use | Written confirmation |
| Offline distribution rights | Mandatory for offline packs | Written confirmation |
| Coverage for target years | 20% | Subject/year audit |
| Answer/editorial quality | 20% | Expert-reviewed sample |
| Cost per usable, rights-cleared question | 15% | Measured costs |
| Schema stability | 10% | Fixture and contract tests |
| Reliability and rate limits | 10% | Test results/SLA |
| Explanations and metadata | 10% | Sample review |
| Support and update policy | 5% | Provider confirmation |
| Exit/deletion terms | 10% | Written terms |

Rights are mandatory gates regardless of total score.

## 18. Rollout plan

### Phase 1 — Provider evaluation
1. Register test accounts.
2. Review documentation and terms.
3. Ask about commercial display, persistent storage, offline packs, AI processing, attribution and termination.
4. Test representative subjects/years and compare answers.
5. Save sanitized response fixtures for tests.

### Phase 2 — First adapter
1. Add contract and DTOs.
2. Add config and secure environment variables.
3. Implement one adapter after confirming production endpoint, credentials, quota and rights.
4. Add health check and fixture tests.
5. Keep imports disabled by default.
6. Before building graded practice on ALOC assessment sessions, confirm how submitted answers are scored and whether the selected plan permits the intended display and learner workflow.

### Phase 3 — Staging import
1. Add batch/item migrations after checking `database.md`.
2. Add validation, idempotency, duplicate detection and rights gate.
3. Add admin-only start/status/retry endpoints.
4. Import a small sample to staging.

### Phase 4 — Review and expand
1. Verify answers, options, exam year, subject, source and rights.
2. Publish only eligible content.
3. Add a second adapter only if it improves coverage, cost, quality or reliability.
4. Add coverage reporting, budgets and alerts.

## 19. Acceptance criteria

The pilot is ready when:
- one adapter passes all fixture tests;
- vendor-specific responses normalize to the same DTO;
- secrets stay server-side;
- local approved questions continue working if a provider is disabled;
- imports are resumable and idempotent;
- duplicates are flagged safely;
- provenance is retained;
- rights independently gate display, storage, offline use and AI processing;
- unverified/rights-pending content cannot be silently published as official;
- admins can view batch status, errors, quota and coverage;
- spending limits can pause imports;
- the provider's written terms permit the intended commercial use.
- the provider has confirmed an answer submission/scoring path before any ALOC session is presented as a graded exam.

## 20. Next implementation action

### Learner practice with partner answers

The learner search can start a provider-specific practice attempt using the exact response already fetched for that search. Answer keys remain server-side until submission; the server scores the attempt from the returned answer keys, then labels the revealed option **Verified answer**. Search responses are held in short-lived cache for 15 minutes and active attempts for 120 minutes. Attempts are scoped to the signed-in learner and expire automatically; they are not inserted into the local question bank or permanent practice history. Only questions with a valid answer option are included in scored sets. API credentials and the existing provider enabled/rights flags remain required.

Implement in this order:
1. Contract, DTOs and configuration.
2. One provider adapter and fixture tests.
3. Import batch/item migrations.
4. Staging importer, rights gate and duplicate detection.
5. Admin status/start/retry controls.
6. Small coverage audit.
7. Small staging import and human review.
8. Second provider only after the first workflow passes.

Do not enable automated production imports or auto-publication until rights and editorial checks are confirmed.
