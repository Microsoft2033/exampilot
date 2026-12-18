# ExamPilot — System Architecture

**Document status:** Initial architecture specification  
**Product:** ExamPilot (working name; brand and domain clearance remain open)  
**Primary market:** Nigeria  
**Platforms:** Responsive web application and Progressive Web App (PWA)  
**Backend:** Laravel  
**Frontend:** Blade, Tailwind CSS, Alpine.js  
**Database:** MySQL  
**Primary users:** Students, parents/guardians, teachers, school administrators, tutorial centres, and platform administrators

---

## 1. Purpose and Architectural Goals

This document describes the proposed technical architecture for ExamPilot, an AI-powered examination preparation platform for Nigerian students. It is intended to guide implementation, testing, deployment, and future expansion.

### Product capabilities

- Past-question discovery and practice for WAEC, NECO, JAMB, NABTEB, and other supported examinations.
- A question archive targeting 1995 onward, subject to availability, verification, and content rights.
- Objective and theory question workflows.
- AI question solving, image interpretation, explanations, practice generation, and theory feedback.
- Timed mock examinations and performance reporting.
- Free and paid access, examination packages, subscriptions, AI credits, and school licences.
- Downloadable question sets and offline practice through a PWA.
- School and teacher workflows.
- Content management, answer verification, rights tracking, support, and auditability.

### Architectural goals

1. **Correctness:** Verified answers, exam submissions, payments, and entitlements must be handled reliably.
2. **Security:** Enforce authorisation on the server and protect student data, uploads, payment flows, and AI endpoints.
3. **Cost control:** AI use must be measurable, rate-limited, and bounded by entitlements.
4. **Mobile performance:** Support common mobile devices and variable network conditions.
5. **Maintainability:** Use clear module boundaries without introducing unnecessary microservices.
6. **Scalability:** Start with a modular Laravel application and allow high-load components to be separated later.
7. **Auditability:** Track material changes to questions, answer keys, payments, entitlements, and administrative actions.
8. **Privacy:** Collect only necessary data and define retention, access, and deletion rules.
9. **Content rights:** Record the source and permitted uses of each imported or published content item.
10. **Operational simplicity:** Prefer managed or well-supported components and keep deployment practical for an initial release.

---

## 2. Architecture Decision Summary

| Area | Initial decision |
|---|---|
| Application style | Modular monolith |
| Backend | Laravel |
| UI rendering | Server-rendered Blade pages |
| Interactive UI | Alpine.js for focused interactions |
| Styling | Tailwind CSS |
| Database | MySQL with InnoDB |
| Authentication | Laravel-supported email authentication; require verified email for student workspace access |
| Authorisation | Policies, gates, and role/permission checks |
| API | Versioned JSON API for PWA sync and integrations where needed |
| Examination content APIs | Multiple approved APIs behind Laravel server-side adapters and a provider registry |
| AI integration | Server-side provider adapter; no provider secrets in the browser |
| Payments | Provider-hosted or provider-approved checkout; server-side verification |
| Background work | Laravel queues; use a database queue initially, Redis when justified |
| Scheduling | Laravel scheduler |
| Caching | File/database cache initially as appropriate; Redis when operationally available |
| File storage | Private local storage initially or object storage when available |
| Search | MySQL indexes and full-text search initially; dedicated search later if needed |
| PWA | Web app manifest, service worker, explicit download management, IndexedDB for offline sessions |
| Observability | Structured logs, error reporting, health checks, queue monitoring, usage/cost metrics |
| Deployment | Production-ready Linux hosting; shared hosting only if queue, scheduler, storage, and process constraints are understood |
| Architecture evolution | Extract services only when measured scaling or reliability needs justify it |

### ALOC content integration

ExamPilot supports multiple external examination-content APIs through a Laravel provider registry and normalized question DTOs. ALOC and SdashAPI are the first adapters, not the only sources. Each enabled provider has its own adapter, credentials, rate and credit handling, pagination behavior, and attribution. Record and enforce that provider's rights for display, storage, offline use, and AI processing before using its content. The registry can search enabled providers independently; one provider failure must not discard successful results from other sources. The local bank remains separate for authorized content management; learner Past Questions search uses enabled APIs only. The browser must never call an external provider directly or receive its API key. Keep question APIs distinct from the AI tutor provider decision: use of any third-party model with source content requires explicit permission from that source.

Learner past-question search fetches results from all enabled, rights-approved APIs and does not use the ExamPilot local bank as a search source. Present the results as one ExamPilot question search without source-category labels. Preserve any provider attribution required by the applicable plan. Use each returned answer key for server-side scoring and reveal it as **Verified answer** after submission, without manual ExamPilot review. Keep provider and external question ID in the temporary server-side attempt for traceability. API searches and attempts use short-lived cache scoped to the signed-in learner; enforce provider-specific rights and retention limits. The local bank remains available to authorized content-management workflows.

Do not bulk mirror ALOC questions into ExamPilot's permanent question bank. The published ALOC terms describe operational caching for at most 48 hours, require active paid access for commercial delivery, prohibit using ALOC responses to train, fine-tune, distill, evaluate, or benchmark third-party models, and prohibit systematic crawling. Follow user-initiated, filtered, paginated API access and store only ExamPilot-owned learner activity and the minimum ALOC identifiers/metadata needed for operation, subject to the applicable plan. Verify current plan, production base URL, endpoint schemas, and terms before production integration. The developer documentation currently lists `https://dev.aloc.com.ng/api/v1` as the base URL.

References: [ALOC getting started](https://www.aloc.com.ng/docs/getting-started), [ALOC assessment engine](https://www.aloc.com.ng/docs/assessments), [ALOC developer terms](https://www.aloc.com.ng/terms).

### Why a modular monolith?

The first release needs one coherent application for accounts, questions, practice, subscriptions, AI, and administration. A modular monolith keeps deployment and transactions manageable while enforcing boundaries in code. Microservices would add operational overhead before the product has demonstrated the need.

---

## 3. High-Level System Context

```text
Student / Teacher / School Admin / Platform Admin
                         |
                  Browser / PWA
                         |
              HTTPS + Web Application
                         |
       +-----------------+------------------+
       |                 |                  |
  Laravel Web       Versioned API       Static Assets
  (Blade/UI)        (JSON endpoints)    (CSS/JS/icons)
       |                 |
       +-----------------+
                         |
                Application Modules
                         |
       +-----------------+--------------------------+
       |                 |             |            |
   MySQL DB          Queue/Jobs     File Storage   Cache
       |                 |             |            |
       |                 +-------> AI Provider     |
       |                           Payment Provider |
       +-------------------------------------------+
```

External providers are accessed only through server-side adapters. The browser must never receive secret API keys. Payment callbacks and AI results must be validated and handled according to provider-specific requirements.

---

## 4. Application Structure and Module Boundaries

Organise the code by business capability. Keep Laravel conventions where they help new developers understand the project.

A possible structure:

```text
app/
├── Actions/
│   ├── Exams/
│   ├── Questions/
│   ├── Practice/
│   ├── Billing/
│   └── AI/
├── Console/
├── Enums/
├── Events/
├── Exceptions/
├── Http/
│   ├── Controllers/
│   │   ├── Web/
│   │   └── Api/V1/
│   ├── Middleware/
│   ├── Requests/
│   └── Resources/
├── Jobs/
├── Listeners/
├── Mail/
├── Models/
├── Policies/
├── Providers/
├── Services/
│   ├── AI/
│   ├── Payments/
│   ├── Entitlements/
│   ├── ContentImport/
│   └── OfflineSync/
└── Support/
```

This is a suggested layout, not a requirement to create empty folders for every module. Keep classes focused and introduce additional layers when they provide a clear benefit.

### Main modules

#### Identity and access
- Registration, sign-in, verification, password reset, sessions.
- User profiles and preferences.
- Roles, permissions, school membership, and account status.
- Age-appropriate privacy and consent workflows where required.

#### Examination catalogue
- Examination bodies and types.
- Examination sessions, years, papers, subjects, and topics.
- Content availability and supported exam formats.

#### Question bank
- Question text, options, images, diagrams, marks, and metadata.
- Answer keys, explanations, source references, and verification status.
- Content rights, provenance, import history, and version history.

#### Practice and exam sessions
- Practice sessions, responses, navigation state, and review flags.
- Timed exam attempts, submission, marking, results, and review.
- Idempotent submission and recovery.

#### AI learning
- Text and image question-solving requests.
- Conversational tutor sessions.
- Prompt/context construction, retrieval, provider calls, and output validation.
- Usage metering, credit reservation, failure handling, and feedback.

#### Billing and entitlements
- Plans, prices, subscriptions, one-time packages, and AI credit packs.
- Payment attempts, provider events, refunds, and transaction reconciliation.
- Server-side feature entitlement checks.

#### Offline learning
- Downloadable question-set manifests.
- Offline session IDs and synchronisation endpoints.
- Conflict handling, content versioning, and entitlement revalidation.

#### Schools and teaching
- Schools, memberships, classes, enrolments, assignments, assessments, and reports.
- Scoped access to student data.
- School-level subscription and seat management.

#### Administration and quality
- Content review queues.
- Answer and explanation verification.
- Rights and takedown workflows.
- User support, audit logs, analytics, and operational controls.

---

## 5. Data Ownership and Core Domain Model

The database is the source of truth for user identity, question metadata, verified answer status, exam results, payments, entitlements, AI usage, and school relationships.

### 5.1 Identity and institutions

Core entities:
- `users`
- `user_profiles` if profile data merits separation
- `roles` and `permissions`, or a compatible role/permission package
- `schools`
- `school_memberships`
- `classes`
- `class_enrollments`
- `guardian_relationships` where required and appropriate

A user may have more than one role, subject to explicit permission rules. A school membership must include a school ID, role, status, and relevant timestamps. Do not infer school access from an email domain alone.

### 5.2 Examination catalogue

Core entities:
- `examination_bodies`
- `examination_types`
- `examination_sessions`
- `subjects`
- `topics`
- `examination_papers`
- `paper_subjects` where needed for flexible relationships

Store year/session and paper metadata explicitly. Use foreign keys and unique constraints to prevent accidental duplicate catalogue entries.

### 5.3 Question bank and content provenance

Core entities:
- `questions`
- `question_options`
- `answer_keys`
- `answer_explanations`
- `question_topics`
- `question_assets`
- `content_sources`
- `content_rights`
- `question_versions`
- `content_review_events`
- `content_import_batches`

Important principles:
- Keep original source material distinct from platform-edited or normalised text.
- Record source provenance and rights before publication.
- Track whether an answer is official, independently verified, or AI-generated.
- Version published question/answer content so corrections can be traced.
- Use a review workflow before publishing unverified answers.
- Support image-based questions and diagrams without embedding large files directly in MySQL.
- Avoid treating an AI answer as official merely because it is plausible.

### 5.4 Practice and assessment

Core entities:
- `practice_sessions`
- `practice_session_questions`
- `practice_responses`
- `exam_attempts`
- `exam_attempt_questions`
- `exam_responses`
- `exam_results`
- `bookmarks`
- `study_plans`
- `study_plan_tasks`
- `question_feedback_reports`

Use snapshots for the question text/options/marking configuration needed to preserve the meaning of an active attempt, or store immutable question-version references. If content changes later, an old submitted attempt must remain explainable and auditable.

### 5.5 AI learning

Core entities:
- `ai_conversations`
- `ai_messages` where retaining messages is justified
- `ai_requests`
- `ai_usage_ledger`
- `ai_credit_accounts` or a derived balance over an immutable ledger
- `ai_feedback_reports`
- `ai_prompt_versions` where prompt governance is needed

For image-based question solving, use Tesseract OCR on the server to extract text from a validated temporary upload. Show the recognized text for learner correction before submitting it to the AI provider or charging AI credits. Do not retain the uploaded image after OCR. Treat diagrams, handwriting, and complex equations as OCR limitations and let the learner add a text description.

Do not store complete conversations indefinitely by default. Define retention, deletion, and access rules. Avoid placing question text, uploaded images, or student identifiers into general analytics logs.

### 5.6 Billing and entitlements

Core entities:
- `plans`
- `plan_prices`
- `subscriptions`
- `subscription_events`
- `product_packages`
- `package_purchases`
- `payments`
- `payment_provider_events`
- `refunds`
- `entitlements`
- `ai_credit_transactions`
- `invoices` or receipts as required

Treat provider events as untrusted until signatures and transaction details are verified. Use provider transaction references and idempotency keys to avoid duplicate payments or entitlements.

### 5.7 Offline data

Core entities:
- `downloadable_sets`
- `downloadable_set_versions`
- `offline_sync_sessions`
- `sync_operations` if needed for conflict and idempotency tracking

Do not store all offline response data in a single opaque field if it prevents validation, querying, or reliable recovery. Define a versioned payload format and strict server-side validation.

The initial offline practice flow starts from an existing, authenticated practice session. Only local single-choice questions whose current source explicitly allows display, practice, and offline use, and which have a currently verified answer key, may be packaged. Packs are versioned, expire 14 days after session start, and omit answer keys. The service worker caches only the offline shell and public static assets; it never caches navigation responses or API responses. Packs and draft answers are stored in IndexedDB and cleared at sign-out or when a different account is detected. Synchronization requires the owning signed-in student, rechecks publication, question version, answer-key, and offline rights, then scores on the server. A unique client operation ID and payload hash make retries idempotent and changed-payload retries conflict rather than duplicate results. External-provider questions and theory questions are not included in this initial offline flow.

### 5.8 Audit and operations

Core entities:
- `audit_logs`
- `admin_actions`
- `support_tickets` where in scope
- `feature_flags` if required
- `outbox_events` if reliable event delivery becomes necessary

Audit logs should record actor, action, target, timestamp, and safe metadata. Do not log passwords, payment secrets, full authentication tokens, or unnecessary personal data.

---

## 6. Database Design Principles

1. Use InnoDB and foreign keys for relational integrity.
2. Use `utf8mb4` and a suitable collation.
3. Use UTC for stored timestamps; display them in the user's chosen or configured timezone.
4. Choose a consistent ID strategy. Standard numeric IDs are acceptable initially; UUID/ULID identifiers may be useful for externally exposed session and sync identifiers.
5. Add indexes based on real access patterns, such as exam body/year/subject, question status, topic mapping, user session history, payment reference, and school membership.
6. Use unique constraints for external transaction references, stable idempotency keys, and catalogue combinations that must be unique.
7. Use decimal types for monetary values; never use floating-point arithmetic for payment amounts.
8. Store currency explicitly, initially supporting NGN.
9. Use transactions for payment fulfilment, exam submission, credit ledger updates, and entitlement changes.
10. Prefer immutable financial and credit ledger entries over destructive balance edits.
11. Use soft deletion only when its semantics are clear. Content removal for rights or privacy requests needs a deliberate retention and purge policy.
12. Do not use JSON columns as a substitute for core relational structure. JSON is appropriate for flexible provider payloads or versioned metadata after sensitive fields are removed.
13. Design data migrations to be reversible where practical and safe for existing data.
14. Test migrations on realistic data volumes before large imports.

---

## 7. Authentication and Authorisation

### Authentication

Use Laravel's supported authentication mechanisms. Select the exact scaffolding and verification approach during implementation.

Requirements:
- Secure password hashing using Laravel's configured hasher.
- Email or phone verification according to the selected flow.
- Rate-limited login, verification, password reset, and recovery endpoints.
- Session rotation after login and privilege changes.
- Secure, HTTP-only, SameSite cookies and HTTPS in production.
- Multi-factor authentication for platform administrators where practical.
- Session revocation and account recovery processes.
- No plaintext password storage or display.

### Authorisation

Use server-side policies and permissions for every protected action.

Examples:
- Students can only access their own private results, conversations, purchases, and profile.
- Teachers can access only classes and students within their authorised school scope.
- School administrators can manage only their own institution.
- Content reviewers can edit or verify content only within assigned permissions.
- Financial administrators can perform payment/refund actions only if explicitly authorised.
- Platform administrators should use least privilege and have sensitive actions audited.

Never trust a role, price, user ID, school ID, subscription status, credit balance, or permission supplied by the browser without server-side validation.

---

## 8. API Design

The initial application can use normal Laravel web routes for server-rendered pages. Use a versioned JSON API for offline sync, asynchronous UI actions, and future clients.

Base path: `/api/v1`

Example endpoint families:

### Catalogue
- `GET /exam-bodies`
- `GET /examinations`
- `GET /subjects`
- `GET /topics`
- `GET /questions`
- `GET /questions/{question}`

### Practice
- `POST /practice-sessions`
- `GET /practice-sessions/{session}`
- `PUT /practice-sessions/{session}/responses/{question}`
- `POST /practice-sessions/{session}/submit`
- `GET /practice-sessions/{session}/results`

### Mock examinations
- `POST /exam-attempts`
- `GET /exam-attempts/{attempt}`
- `PUT /exam-attempts/{attempt}/responses/{question}`
- `POST /exam-attempts/{attempt}/submit`
- `GET /exam-attempts/{attempt}/results`

### AI
- `POST /ai/solve`
- `POST /ai/conversations`
- `POST /ai/conversations/{conversation}/messages`
- `POST /ai/feedback`

### Downloads and sync
- `GET /downloads`
- `POST /downloads/{set}/manifest`
- `POST /offline/sync`
- `GET /offline/sync/{syncId}`

### Billing
- `GET /billing/plans`
- `POST /billing/checkout`
- `GET /billing/transactions`
- `GET /billing/entitlements`
- `POST /billing/credits/checkout`

These are proposed contracts at the route-family level. Request schemas, response schemas, error codes, authentication rules, idempotency behaviour, and per-route limits must be specified before each endpoint is implemented.

### API conventions

- Use consistent JSON response envelopes where appropriate.
- Validate all inputs with Laravel Form Requests or equivalent validators.
- Return appropriate HTTP status codes.
- Paginate large collections.
- Use explicit resource serializers rather than returning database models indiscriminately.
- Apply rate limits by user and, where appropriate, IP, account age, endpoint cost, and entitlement.
- Do not expose internal stack traces.
- Use request IDs for safe troubleshooting.
- Require CSRF protection for cookie-authenticated state-changing requests.
- Apply CORS restrictions only for actual cross-origin clients; do not use permissive wildcard rules with credentials.
- Use idempotency keys for operations that can charge money, consume credits, or create irreversible records.

---

## 9. AI System Architecture

### 9.1 Request flow

```text
Student
  |
  v
Authenticated AI endpoint
  |
  +--> Validate request and upload
  |
  +--> Check account, age/privacy rules, entitlement, quota, and abuse limits
  |
  +--> Create request record and reserve applicable credits
  |
  +--> Identify task: solve / explain / hint / theory feedback / practice
  |
  +--> Retrieve relevant authorised question and learning context
  |
  +--> Call server-side AI provider adapter
  |
  +--> Validate and normalise the result
  |
  +--> Store minimal permitted metadata and usage
  |
  +--> Settle or release credit reservation
  |
  v
Return structured response to student
```

### 9.2 Provider abstraction

Define a small provider interface so the application is not tightly coupled to one AI vendor. It should support only capabilities the selected provider actually offers, such as:
- Text generation
- Image input
- Structured output
- Token/usage reporting

Provider adapters must handle timeouts, transient errors, safe retries, request IDs, and provider-specific usage metadata.

Do not retry non-idempotent provider calls blindly. A retry policy must avoid duplicate credit charges and unexpected cost.

### 9.3 Retrieval and trusted content

When a user asks about a question in the platform's library:
1. Identify the relevant question and immutable version.
2. Retrieve the verified answer or marking guide, if available and authorised for use.
3. Retrieve relevant topic material.
4. Provide this context to the model with instructions to distinguish sourced information from generated explanation.
5. Validate the result and clearly label its provenance.

If no verified answer exists, the UI must not imply that the answer is official. A human review process should be available for reported or high-impact errors.

### 9.4 Structured task types

Use explicit task types, for example:
- `solve_question`
- `explain_concept`
- `give_hint`
- `generate_practice`
- `evaluate_theory`
- `explain_answer`

Define versioned output schemas for each task. Avoid relying on free-form text parsing for critical fields such as final answer, score estimate, or usage accounting.

### 9.5 Theory evaluation

Where a verified official marking guide is available and licensed, use it as the preferred reference. Otherwise, use a clearly labelled rubric and state that the result is an AI estimate.

Store:
- Rubric/version used
- AI model/provider version where available
- Evaluation timestamp
- Estimated score and maximum, if returned and validated
- Feedback and relevant confidence/limitations
- Review/report status

Do not present AI estimates as official examination results.

### 9.6 AI cost controls

- Enforce per-user and per-plan request limits.
- Set maximum input and output sizes.
- Restrict image formats and upload sizes.
- Track actual provider usage and estimated cost.
- Reserve credits before a billable task and settle or release them exactly once.
- Prevent duplicate submissions with idempotency keys.
- Cache only safe, reusable outputs; do not accidentally share private conversation responses between users.
- Use cheaper models for appropriate tasks and stronger models only where justified by measured quality.
- Provide operational alerts for abnormal spend and error rates.
- Offer clear usage information to students.

---

## 10. Payments, Subscriptions, and Entitlements

### Payment flow

1. The authenticated user selects a plan or package.
2. The server loads the authoritative price and eligibility rules.
3. The server creates a pending payment record and an idempotency reference.
4. The application starts the provider-approved checkout flow.
5. The provider sends a callback/webhook and/or the client returns from checkout.
6. The server verifies the event signature as applicable and independently verifies the transaction with the provider when required.
7. The server checks the reference, amount, currency, status, and intended customer/order.
8. In a database transaction, it marks the payment appropriately and grants the corresponding entitlement or credit ledger entry exactly once.
9. The application records the provider event and exposes the updated status to the user.
10. Reconciliation jobs identify pending or inconsistent transactions.

A browser redirect is not proof of payment. Never grant paid access solely because the client says payment succeeded.

### Entitlements

Feature access should be computed through a central entitlement service. It should consider:
- Active subscription
- Purchased package
- Remaining AI credits
- Expiry and renewal status
- School licence and seat membership
- Any applicable restrictions or refunds

The UI may display an entitlement state, but the server must enforce it on every protected action.

### Financial integrity

- Use decimal arithmetic and explicit currency.
- Make provider transaction references unique.
- Use idempotent webhook processing.
- Keep immutable payment and credit ledger history.
- Audit manual grants, refunds, and adjustments.
- Never store raw card details.
- Keep provider secrets in server-side environment/secret configuration.
- Define refund and cancellation behaviour before launch.

---

## 11. PWA and Offline Architecture

### Online/offline boundary

Offline support is intentionally limited in the first release.

**Can be available offline when downloaded:**
- Approved question sets
- Required question assets
- Selected explanations included in the download
- Local practice sessions and responses
- Local session summaries

**Requires a connection:**
- AI tutor and image solving
- Payments and subscription changes
- New downloads
- Server-side account changes
- Live school reports
- Final server-authoritative entitlement checks

### Browser storage

- Use IndexedDB for structured offline question sets and practice responses.
- Use Cache Storage/service workers for appropriate static assets and explicitly approved resources.
- Do not store passwords, payment secrets, or access tokens in local storage.
- Do not cache sensitive authenticated pages in a shared cache.
- Provide a clear way to remove downloads and local user data.

### Download manifest

Each downloadable set should have a versioned manifest containing:
- Set ID and version
- Question IDs and immutable versions
- Required assets and checksums where practical
- Rights/usage constraints
- Download timestamp
- Content revision information
- Expected payload size

### Synchronisation protocol

Each offline session should have a stable random identifier and versioned payload. The server should:
1. Authenticate the user.
2. Validate payload schema and ownership.
3. Check the set and content versions.
4. Validate answers and session rules.
5. Process each operation idempotently.
6. Return accepted, rejected, and conflict states.
7. Preserve a recoverable record of rejected/conflicting operations where appropriate.

Do not accept client-calculated official scores as authoritative. The server should re-mark synchronised sessions using the relevant answer-key version. If an answer key has changed, preserve the version used for the session and explain any correction.

### Shared-device considerations

Users may share phones. Make sign-out, download removal, local data clearing, and privacy messaging accessible. On sign-out, apply the defined policy for cached user-specific data without silently deleting unsynchronised work.

---

## 12. Examination Session Correctness

Exam attempts are high-integrity records.

### Starting an attempt

The server creates the attempt, determines the allowed questions and rules, records the start time, and calculates the deadline. The client displays the remaining time but does not define the authoritative deadline.

### Saving responses

- Validate question membership in the attempt.
- Validate response format and allowed options.
- Use transactions where needed.
- Prevent one user from editing another user's attempt.
- Preserve response history where audit or recovery requires it.
- Make saves idempotent or version-aware.

### Submission

- Use a transaction and lock the attempt as needed.
- Reject or consistently handle duplicate submission requests.
- Enforce server-side deadline and attempt status.
- Mark against the correct answer-key version.
- Persist the result once.
- Emit follow-up jobs only after the database transaction succeeds.

### Recovery

Define behaviour for:
- Network loss
- Browser refresh
- Device sleep
- Expired session
- Duplicate submission
- Timer expiration
- Server failure during submission
- Offline completion and later synchronisation

The UI must communicate whether responses are saved locally or confirmed by the server.

---

## 13. Queueing, Events, and Scheduled Jobs

Use queues for work that should not block a student's request, such as:
- AI tasks that can safely run asynchronously
- Large content imports
- Image processing
- Report generation
- Email and notification delivery
- Payment reconciliation
- Data cleanup and retention jobs
- Offline sync processing when workload requires it

Use the Laravel scheduler for periodic work such as:
- Pending payment reconciliation
- Expiring entitlements
- Cleanup of expired temporary uploads
- Retention and purge jobs
- Usage summaries
- Operational health checks

For shared hosting, confirm whether long-running queue workers and scheduled jobs can run reliably. If not, use supported cron-triggered processing, a managed queue, or a VPS/worker service. Do not assume shared hosting can operate production queues safely without verifying its limits.

Jobs should be idempotent where possible, have bounded retries, and send exhausted failures to a reviewable failed-job workflow.

---

## 14. Search and Content Import

### Initial search

Use MySQL indexes and full-text search where suitable. Add filters for:
- Examination body/type
- Year/session
- Subject
- Topic
- Paper
- Question type
- Verification/availability status

### Growth path

Consider a dedicated search engine only when measurements show that MySQL search no longer meets latency, relevance, or filtering needs.

### Import pipeline

1. Receive an authorised source file or structured import.
2. Validate file type, size, encoding, and schema.
3. Record the source, rights basis, and import batch.
4. Parse into staging records.
5. Detect probable duplicates.
6. Normalise question and option formats.
7. Validate metadata and required fields.
8. Queue missing answers or content for review.
9. Approve and publish only after required rights and quality checks.
10. Record errors and import provenance.

Imports should be resumable and idempotent. Bulk imports must not bypass publication and rights controls.

---

## 15. Security Architecture

A separate `security.md` should define the threat model and controls in detail. Minimum architectural requirements include:

### Application security
- HTTPS in production.
- Laravel CSRF protection for cookie-authenticated state-changing requests.
- Output escaping and safe rendering of imported question content.
- Strict validation and mass-assignment controls.
- Server-side authorisation policies.
- Secure session configuration.
- Rate limiting for authentication, AI, uploads, search, checkout, and sync.
- No secrets in source control or client bundles.
- Safe error handling and security headers.

### Upload security
- Allowlist supported file types.
- Validate actual file content, not only extension or client MIME type.
- Enforce file and pixel limits.
- Store uploads privately by default.
- Use random storage names.
- Scan or transform risky files when appropriate.
- Prevent path traversal and direct execution.
- Apply retention and deletion policies.

### AI abuse controls
- Per-user and per-IP limits where appropriate.
- Input/output limits.
- Abuse monitoring and spending thresholds.
- Safe handling of prompt injection in uploaded or retrieved content.
- Separation of user-provided text from trusted system instructions.
- No execution of model-generated code or SQL.
- Review/report path for harmful or incorrect responses.

### Payment security
- Verify provider callbacks/webhooks.
- Verify amount, currency, reference, and transaction status.
- Process events idempotently.
- Keep secrets server-side.
- Restrict access to refunds and manual entitlement changes.

### Privacy and minors
- Collect minimal personal information.
- Document data purposes, retention, and access.
- Apply appropriate consent and guardian processes where required.
- Restrict school-level access.
- Avoid unnecessary retention of AI conversations and uploaded images.
- Provide appropriate privacy notices and data-request workflows.

---

## 16. Observability and Operations

The platform should provide enough visibility to detect errors and control costs without collecting excessive student data.

### Logging

Use structured logs with:
- Timestamp
- Severity
- Request/correlation ID
- Relevant internal operation ID
- Module and outcome
- Safe error category

Never log passwords, authentication tokens, full payment credentials, provider secrets, or unnecessary question/conversation content.

### Metrics

Track:
- Request latency and error rate
- Database query latency
- Queue depth and failed jobs
- AI requests, failures, latency, usage, and estimated cost
- Payment confirmation delay and reconciliation discrepancies
- Exam submission failures
- Offline sync success/conflict rates
- Content review backlog
- Storage usage

### Alerts

Set thresholds for:
- Unusual AI spending
- Repeated payment verification failures
- Queue backlog
- Elevated application errors
- Database/storage capacity
- Failed backups
- Repeated authentication abuse

### Backups and recovery

- Automate database and file backups.
- Encrypt backups where supported.
- Store a copy separately from the production host.
- Define retention and access permissions.
- Test restoration regularly.
- Document recovery steps and recovery objectives before launch.

---

## 17. Deployment Architecture

### Initial production deployment

A single production application can initially contain:
- Laravel web application
- MySQL database
- Queue processing compatible with the host
- Scheduled tasks
- Private file storage
- HTTPS and configured domain
- External AI and payment integrations

### Shared hosting considerations

A shared hosting environment may be acceptable for an early, low-traffic release only if it supports the necessary PHP version, Laravel requirements, database features, storage permissions, HTTPS, cron, and required outbound network access.

Potential constraints include:
- Persistent queue workers
- Redis availability
- Long-running jobs
- PHP process and memory limits
- Outbound AI API requests
- Large file processing
- WebSocket or real-time requirements

If the host cannot reliably run background jobs, use a compatible external worker or move to a VPS/cloud deployment before adding workloads that depend on persistent workers.

### Environment separation

Maintain separate local, test/staging, and production environments. Do not use production payment credentials or real student data in development tests.

### Deployment checklist

- Install dependencies using the lock file.
- Build frontend assets in a controlled build environment.
- Configure environment variables securely.
- Run reviewed database migrations.
- Configure writable storage and correct permissions.
- Enable HTTPS and secure cookies.
- Configure scheduler and queues.
- Verify database and file backups.
- Run health checks and smoke tests.
- Confirm payment webhook URLs and signatures.
- Confirm AI provider limits and spend alerts.
- Roll out changes with a rollback plan.

---

## 18. Testing Strategy

### Unit tests
- Entitlement decisions
- Pricing calculations
- Credit ledger accounting
- Answer marking
- Score calculations
- Question selection
- Role and permission helpers
- Sync conflict decisions

### Feature tests
- Registration and verification
- Student question discovery and practice
- Exam attempt creation and submission
- AI quota and credit flows
- Payment verification and webhook idempotency
- School and teacher access boundaries
- Content import and publication controls
- Offline sync authentication and validation

### Integration tests
- AI provider adapter using mocks and controlled contract tests
- Payment provider verification and callbacks
- File storage and image processing
- Queue retries and failed jobs
- Email and notifications

### Security tests
- Cross-user data access attempts
- Cross-school access attempts
- Privilege escalation
- CSRF and session configuration
- Upload validation
- Rate limits and abuse handling
- Payment callback spoofing
- Duplicate credit consumption
- SQL injection and XSS checks
- Sensitive information leakage in logs and API responses

### PWA tests
- Download and open question set offline
- Complete a practice session offline
- Reconnect and sync
- Retry after a sync failure
- Resolve duplicate submissions
- Sign out on a shared device
- Handle updated or withdrawn content

### Quality gates

Do not release a milestone until its acceptance tests pass, high-risk defects are resolved, and relevant privacy/security review is complete.

---

## 19. Phased Implementation Plan

### Phase 0 — Foundation
Deliver:
- Laravel project setup
- Environment configuration
- CI/test workflow
- Design tokens and shared layouts
- Authentication and permissions
- Initial database conventions
- Logging and basic health checks

Acceptance:
- Reproducible installation
- Secure authentication basics
- Tests run in a clean environment
- Secrets are not committed
- Initial responsive shell works on mobile and desktop

### Phase 1 — Catalogue and question bank
Deliver:
- Examination bodies, types, sessions, subjects, and topics
- Question import and review workflows
- Source and rights metadata
- Objective and theory question display
- Verified answer and explanation status

Acceptance:
- Questions can be filtered and paginated
- Unpublished/unverified content follows the configured rules
- Rights metadata is recorded before publication
- Content changes are auditable

### Phase 2 — Practice and exam simulator
Deliver:
- Practice sessions
- Answer saving and review
- Timed attempts
- Server-side marking and results
- Mistake review and bookmarks

Acceptance:
- Duplicate submissions do not create duplicate results
- Deadline rules are server-enforced
- Answers remain associated with the correct question version
- Student data is isolated by authorisation

### Phase 3 — AI tutor
Deliver:
- Provider adapter
- Conversational tutor
- Dedicated question solver
- Image upload and processing
- Structured responses
- Usage tracking, quotas, and feedback reporting

Acceptance:
- Provider failures are handled safely
- AI limits are enforced server-side
- Images are validated and stored privately
- AI-generated answers are clearly labelled
- Usage is accounted for without duplicate charges

### Phase 4 — Monetisation
Deliver:
- Plans and prices
- Checkout
- Payment verification
- Subscriptions and packages
- AI credit ledger
- Entitlement service

Acceptance:
- Client redirects cannot grant paid access
- Webhooks are verified and idempotent
- Payment amount and currency are checked
- Credit changes are transactional and auditable
- Cancellation and failure states are clear

### Phase 5 — PWA and offline practice
Deliver:
- Manifest and service worker
- Downloadable sets
- IndexedDB local sessions
- Sync protocol and conflict states
- Storage management

Acceptance:
- Downloaded sets work offline
- Offline responses survive refresh/restart where supported
- Sync operations are idempotent
- Server revalidates data and recalculates results
- Shared-device data clearing works as documented

### Phase 6 — Study intelligence
Deliver:
- Performance trends
- Topic weakness detection
- Study plans
- Readiness estimates
- Adaptive practice recommendations

Acceptance:
- Recommendations are explainable
- Insufficient data is clearly identified
- Scores are not represented as guaranteed official grades
- Students can adjust their goals and study schedule

### Phase 7 — Schools and teachers
Deliver:
- School membership
- Classes and enrolments
- Assignments
- Teacher reports
- School subscription and seat controls

Acceptance:
- Cross-school access is prevented
- Teacher permissions are enforced on the server
- Student data sharing is clear
- School billing and seat counts are consistent

### Phase 8 — Scale and optimise
Deliver as justified by measured need:
- Dedicated search
- Improved background processing
- Object storage
- Advanced monitoring
- Expanded content archive
- Additional clients and integrations

Acceptance:
- Scaling changes are supported by measurements
- Backup restoration and incident procedures are tested
- Cost and reliability objectives are reviewed

---

## 20. Risks and Mitigations

| Risk | Mitigation |
|---|---|
| Copyright or licence violations | Rights register, source provenance, review workflow, takedown procedure |
| AI hallucinations | Verified retrieval, provenance labels, feedback/reporting, human review |
| Excessive AI spend | Quotas, credit reservations, model routing, monitoring, spending alerts |
| Payment spoofing | Server-side verification, signatures, amount/currency checks, idempotency |
| Duplicate exam results | Transactional submission, stable IDs, idempotency, state transitions |
| Offline conflicts | Versioned payloads, operation IDs, conflict states, server-side re-marking |
| Cross-school data exposure | Explicit membership scopes, policies, automated access tests |
| Shared-hosting limitations | Validate environment early; use external workers or migrate when needed |
| Historical data inaccuracies | Source metadata, verification states, versioning, report-and-correct workflow |
| Privacy risks involving minors | Data minimisation, appropriate consent, retention controls, restricted access |
| Weak willingness to pay | Validate pricing, monitor conversion, test premium value with real users |

---

## 21. Architectural Decisions Still Open

These decisions must be resolved before their respective implementation milestones:

- Final brand name and domain
- Initial examinations, subjects, and licensed content sources
- Exact pricing and AI credit economics
- Authentication and account verification method
- Selected AI provider, models, and data-retention settings
- Selected payment provider(s) and webhook requirements
- Production host and queue strategy
- Object storage provider and backup destination
- Detailed API request/response schemas
- Data retention and account deletion policy
- Guardian/consent requirements for minors
- Exact exam timing, marking, and retake rules
- School licence and seat-count rules
- Search-engine migration criteria

Do not guess provider-specific behaviour. Confirm it against current official documentation when implementing each integration.

---

## 22. Definition of Architecture Readiness

The architecture is ready to guide implementation when:

1. Modules and ownership boundaries are understood.
2. Core data relationships and integrity constraints are documented.
3. Authentication and authorisation rules are explicit.
4. Payment verification and entitlement flows are defined.
5. AI usage, quotas, and cost accounting are defined.
6. Exam attempt and submission correctness rules are defined.
7. Offline data formats and synchronisation behaviour are defined.
8. Content rights and answer verification are first-class concerns.
9. Logging, backups, recovery, and deployment requirements are documented.
10. Milestones have testable acceptance criteria.
11. High-risk assumptions are identified and assigned an implementation-time validation step.

**Source of truth:** This is the initial architecture specification. Record significant changes in this document and update related database, security, API, design, and implementation documents together.
