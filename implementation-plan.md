# ExamPilot Implementation Plan

**Project:** ExamPilot — Nigerian examination preparation platform  
**Document type:** Phased implementation roadmap and delivery checklist  
**Status:** Proposed baseline for development  
**Primary stack:** Laravel modular monolith, Blade, Tailwind CSS, Alpine.js, MySQL, queues, scheduled jobs, and PWA capabilities  
**Initial deployment target:** Shared hosting/cPanel where it meets the security and operational requirements  
**Product scope:** WAEC, NECO, JAMB, NABTEB, and other approved examinations; past-question practice; mock exams; AI tutoring; subscriptions/credits; and school features introduced in controlled phases

---

## 1. Purpose

This document translates the ExamPilot product, design, architecture, database, AI, and security specifications into a practical build sequence. Each phase defines the work, dependencies, deliverables, acceptance criteria, and release gate.

The goal is to deliver a useful, secure, revenue-generating learning product without attempting to build every feature at once or allowing AI and payment complexity to delay the core examination experience.

## 2. Implementation principles

1. Build a dependable question-practice experience before adding optional complexity.
2. Establish authentication, authorization, auditability, and data integrity before paid access.
3. Use one Laravel application with clear module boundaries until real scale requires service separation.
4. Keep the browser UI server-rendered with Blade, enhanced by Alpine.js; do not introduce a SPA unless a demonstrated need justifies it.
5. Treat exam content, answer keys, rights metadata, and verification status as first-class data.
6. Keep AI behind a provider abstraction, strict budgets, output validation, and an auditable credit ledger.
7. Ship small, testable increments with acceptance criteria and database migrations.
8. Do not use real payment credentials, real student data, or production AI keys in development.
9. Every phase must include authorization tests, failure handling, and relevant documentation.
10. Keep shared hosting as a deployment option, not an excuse to omit queues, backups, secure file storage, or operational controls.

---

## 3. Product release strategy

This roadmap is the source of truth for product scope, release order, and release gates. The detailed schema sequence is maintained in `database-migration-plan.md`; it must follow this roadmap and must not pull later-release features into the MVP.

### Release 1 — Secure learning MVP

The first public release should let a student create an account, browse available examinations and subjects, practice multiple-choice questions, review explanations and results, and manage a basic study history. Content must have a documented source and appropriate publication rights.

Include:
- Registration, login, verification, password reset, and account settings.
- Examination catalogue: exam body, exam type, year, subject, topic, and question metadata.
- Question practice with answer submission, feedback, progress, and explanations where available.
- Search and filters.
- Student dashboard and practice history.
- Admin question/content management with draft, review, publish, and retire states.
- Basic pricing/plan presentation. Paid checkout and entitlements belong to Release 2.
- Security baseline, backups, audit events, and operational monitoring.

Do not make every past paper from 1995 onward a launch blocker. Launch with a smaller, accurate, legally usable collection and expand by subject/year after quality and rights checks.

### Release 2 — Exam simulator and paid learning

Add timed mock examinations, subscriptions/entitlements, payment reconciliation, exam review, and richer analytics. Mock exams and billing can be developed as parallel workstreams after the practice MVP; both must pass their own release gates before Release 2 launch. Defer AI credits and AI features to Release 3.

### Release 3 — AI tutor

Add source-aware MCQ explanations, theory-question assistance, image-based question solving, topic tutoring, and AI-generated practice. Roll out features behind feature flags and budgets.

### Release 4 — PWA and offline learning

Add installability, selected downloadable practice packs, offline answer capture, safe sync, and conflict handling. Offline answer keys and content must respect licensing terms.

### Release 5 — School and teacher tools

Add school onboarding, class membership, teacher assignments, class reports, school administration, and tenant-isolation controls. Do not enable school data features until cross-school access tests pass.

### Release 6 — Growth and optimization

Add referrals or promotions only if the business model supports them, content contribution/review workflows, improved analytics, performance tuning, accessibility improvements, and infrastructure upgrades based on measured needs.

---

## 4. Dependencies and critical path

The high-level dependency chain is:

1. Confirm product decisions and legal/content assumptions.
2. Set up repository, environments, CI checks, and Laravel foundation.
3. Build schema and core identity/access control.
4. Build examination catalogue and content workflow.
5. Build practice sessions, submissions, results, and progress.
6. Build admin operations and content-quality checks.
7. Complete security and backup baseline for the MVP.
8. After the practice MVP, build timed mock exams and verified paid access as parallel Release 2 workstreams.
9. Implement AI request/usage infrastructure and, if sold, the credit ledger.
10. Deliver bounded AI features.
11. Deliver PWA/offline features.
12. Deliver school features.
13. Run release-specific launch reviews, operational rehearsals, and staged releases.

After the practice MVP, timed mock exams and billing can proceed in parallel. Billing depends on identity, authorization, audit, and transaction foundations; mock exams depend on stable practice sessions and server-side scoring. AI depends on the account, content, queue, privacy, and budget foundations, and on billing only if AI credits are sold. PWA depends on stable practice submissions and rights-cleared offline content. School functionality depends on tenant isolation and explicit membership permissions.

---

## 5. Phase 0 — Product decisions and project setup

### Tasks

- [ ] Confirm first-launch exams and subjects.
- [ ] Define the minimum useful content collection and target coverage.
- [ ] Create a content-rights register: source, owner, license/permission, permitted display, offline use, and AI-processing restrictions.
- [x] Select ALOC and SdashAPI as initial examination-content APIs, not exclusive sources. Use a server-side provider registry and adapter per approved API; record each provider's plan, rights, retention, and AI-use restrictions before production use.
- [ ] Confirm initial monetization: free features, paid plans, AI credits, and trial policy.
- [ ] Select a payment provider and document its server-side verification/webhook process.
- [ ] Select an AI tutor provider for text and, if needed, image input; review retention and training terms separately from ALOC. Do not submit ALOC-sourced content to a third-party model unless current terms expressly permit that use.
- [ ] Confirm whether users sign up with email, phone, or both.
- [ ] Define roles and staff permissions for the first release.
- [ ] Define retention and deletion policies for student data, AI requests, images, and audit logs.
- [ ] Confirm the actual cPanel layout, PHP version, database limits, cron support, queue options, and secure private-storage options.
- [ ] Establish repository, branch rules, issue tracker, and environment strategy.
- [ ] Agree on baseline accessibility, performance, and browser-support targets.

### Deliverables

- Product scope and launch backlog.
- Decision log.
- Content-rights and source register.
- Provider integration notes.
- ALOC integration decision and current API/terms review.
- Local, staging, and production environment plan.
- Acceptance criteria for Release 1.

### Acceptance criteria

- Scope and non-goals are written down.
- No planned content source is assumed to be free to republish without review.
- Payment and AI provider choices have been evaluated for integration, privacy, and cost.
- Deployment constraints are verified rather than assumed.

---

## 6. Phase 1 — Repository, Laravel foundation, and environments

### Tasks

- [ ] Create the Laravel application using a currently supported version compatible with the host.
- [ ] Pin PHP and dependency versions for local, CI, and production environments.
- [ ] Configure `.env.example` without real secrets.
- [ ] Configure `APP_ENV`, `APP_DEBUG`, URL, timezone, mail, database, cache, session, queue, and filesystem settings per environment.
- [ ] Keep application source and private storage outside the public web root where the host permits.
- [ ] Configure Tailwind CSS and Alpine.js for the selected Laravel build pipeline.
- [ ] Create a consistent Blade layout, navigation, flash messages, form errors, loading states, and empty states.
- [ ] Add health checks that reveal service availability without exposing internal details.
- [ ] Configure code style, static analysis where practical, and automated tests.
- [ ] Establish migration and seed-data conventions.
- [ ] Create CI checks for tests, dependency integrity, and build artifacts.
- [ ] Add a deployment runbook and rollback/recovery notes.

### Deliverables

- Bootable Laravel application.
- Working local and staging environments.
- Shared Blade layout and basic UI components.
- Automated test command and initial CI workflow.
- Documented deployment procedure.

### Acceptance criteria

- A clean clone can be installed using documented commands.
- Migrations and safe development seeders run reliably.
- Production debug mode is disabled and secrets are not committed.
- Tests run before deployment.
- The public document root cannot expose `.env`, source control data, private uploads, or database dumps.

---

## 7. Phase 2 — Authentication, permissions, and account safety

**Initial implementation decisions:** use email and password for student accounts; require email verification before workspace access; defer phone sign-in. Use the project's database-backed role and permission model. Administrator sign-in requires TOTP MFA; scoped editor/reviewer role changes are permission-gated, reasoned, audited, and invalidate active admin sessions.

### Tasks

- [ ] Implement registration, login, logout, email verification, password reset, and profile management.
- [ ] Use Laravel's secure password hashing; never store plaintext passwords.
- [ ] Add login, verification, and password-reset throttling.
- [ ] Configure secure session cookies and session regeneration.
- [ ] Implement roles and permissions for student, content reviewer, support, finance, administrator, and super administrator as needed.
- [ ] Implement Laravel policies and gates for protected resources.
- [ ] Protect sensitive fields against mass assignment.
- [x] Add mandatory TOTP MFA for privileged staff accounts, encrypted secrets, one-time hashed recovery codes, and protected recovery-code replacement.
- [x] Revoke active admin sessions after scoped staff role or status changes using an account session version, independent of session driver.
- [ ] Add audit events for role changes and security-sensitive account actions.
- [ ] Write feature tests for unauthorized access and IDOR scenarios.

### Deliverables

- Secure identity module.
- Permission matrix.
- Policies and authorization tests.
- Account recovery and privileged-access procedure.

### Acceptance criteria

- Students cannot view or modify another student's records.
- Ordinary users cannot assign roles or modify verification/financial fields.
- Staff privileges are enforced server-side.
- Rate limits and generic recovery responses prevent straightforward account enumeration and abuse.
- Privileged accounts support MFA before public launch.

---

## 8. Phase 3 — Examination catalogue and question bank

**Implementation progress:** The current release has catalogue tables and question-bank tables for source rights, question identity, immutable versions, MCQ options, answer keys, explanations, reports, and review history. The content workflow supports private drafts, topic tagging, independent answer and explanation review, rights-checked publication, triage/resolution of student reports, creation and rejection of corrected immutable revisions, and audited retirement. Rollback restores a prior version while keeping it blocked if rights, answer verification, or open reports make publication unsafe. Learner Past Questions search now queries enabled external APIs rather than the local bank; the local bank remains for authorized content management. API-backed practice attempts use short-lived server-side cache and are not persisted to local progress history. Automated tests cover core operational and authorization behavior; full launch security, privacy, content coverage, and hosting gates remain documented in `docs/production-runbook.md`. ALOC questions are not mirrored into these tables by this work.

### Tasks

- [ ] Implement exam bodies, examination types, subjects, years, topics, and relevant catalogue relationships.
- [ ] Implement question, option, answer-key, explanation, source, rights, verification, and revision-history records.
- [ ] Support relevant question types for the launch scope, beginning with single-answer MCQ.
- [ ] Add a controlled workflow: draft → review → verified/published → retired or disputed.
- [ ] Implement admin question creation, editing, preview, review, publish, and retirement.
- [ ] Provide a reliable admin workflow for adding and reviewing questions. Defer bulk import tooling and large-scale editorial operations to Batch 17 unless the MVP content volume requires them.
- [ ] Keep answer keys and review notes protected from unauthorized access.
- [ ] Store source/provenance and rights status for each content item or clearly defined content batch.
- [x] Add correction/reporting workflow for potentially incorrect questions or answers, including immutable corrected versions and independent review.
- [ ] Build search and filtering by exam, year, subject, topic, and question type.
- [ ] Add pagination, query limits, and scraping-abuse controls.
- [ ] Create seed content only for local development; do not invent official past questions or answers.

### Deliverables

- Examination catalogue.
- Question-bank administration screens.
- Basic admin question-entry and content-review workflow.
- Source and rights metadata.
- Search/filter endpoints and views.

### Acceptance criteria

- Every published question has the required metadata and an appropriate rights status.
- Unreviewed content is not presented as verified.
- Unauthorized users cannot read protected answer keys or edit published content.
- Content cannot be published without its required source, verification, and rights checks.
- Search results remain scoped to the user's permitted content.

---

## 9. Phase 4 — Practice sessions, scoring, and student dashboard

**Student overview:** The learner progress page now summarizes submitted scored practice and mock-exam responses, accuracy and subject coverage per active examination, recent sessions, and subject accuracy. Its preparation indicator is 70% scored-answer accuracy plus 30% active-subject coverage; it is explicitly presented as an early study signal, not an exam outcome prediction. Fewer than 20 scored answers are labeled an early estimate. Topic-level progress analytics remain future work.

### Tasks

- [ ] Create practice-session lifecycle and response records.
- [ ] Support question selection by exam, subject, year, topic, and configured practice mode.
- [ ] Implement answer submission and server-side scoring.
- [ ] Prevent duplicate or conflicting submissions using defined session state and constraints.
- [ ] Store attempts, selected answers, score, timestamps, and review state.
- [ ] Display explanations and correct answers only at the appropriate stage for the practice mode.
- [x] Build student overview with recent activity, subject accuracy, practice history, and examination readiness.
- [ ] Add topic-level progress analytics.
- [x] Add session expiration and abandoned-session behavior with a scheduled 14-day cleanup command.
- [ ] Ensure score calculations are server-side and tested against tampered requests.
- [ ] Add tests for partial sessions, repeated submissions, invalid question IDs, and session ownership.

### Deliverables

- Practice engine.
- Results and answer review screens.
- Student dashboard.
- Practice history and progress summaries.

### Acceptance criteria

- Results are calculated server-side from authorized question data.
- Students can access only their own sessions and results.
- Repeated requests cannot corrupt scores or create unintended duplicate attempts.
- The UI clearly distinguishes unanswered, incorrect, correct, and ungraded responses.
- Progress metrics are reproducible from stored attempts.

---

## 10. Phase 5 — Timed exam simulator

**Implementation progress:** The learner-facing timed mock exam flow fetches questions from all enabled and rights-approved API providers. It filters to questions that include an answer key, temporarily caches the selected set and answers, saves responses during the attempt, enforces a server-generated deadline, and reveals provider-returned answers only after submission. Attempts are temporary and are not included in permanent progress history. Provider account errors can prevent a paper from starting until credentials and access are corrected. Configurable multi-subject blueprints, advanced navigation, school assignments, integrity signals, and additional result analytics remain future work.

### Tasks

- [ ] Define mock-exam configuration: duration, subject mix, question count, navigation rules, and scoring policy.
- [x] Implement server-controlled start/end times.
- [x] Support save-and-resume where the chosen exam rules allow it.
- [x] Implement auto-submit or safe finalization at expiry.
- [ ] Define handling for refreshes, connection loss, duplicate submissions, and time drift.
- [x] Protect correct answers until the configured reveal stage.
- [x] Build result summary and review flow.
- [ ] Add integrity controls without claiming that a browser exam can fully prevent cheating.
- [x] Test server deadline calculation and use consistent stored timestamps.

### Deliverables

- Timed mock-exam engine.
- Exam instructions and timer UI.
- Finalization and results workflow.

### Acceptance criteria

- The server is authoritative for deadlines and finalization.
- Replayed or late submissions follow a documented rule.
- Users cannot change question sets or scores through browser manipulation.
- The product explains that mock exams are practice tools, not official exam registrations or results.

---

## 11. Phase 6 — Monetization, payments, and entitlements

**Implementation progress:** Product and versioned price records, subscriptions and time-bounded entitlements are in place. Paystack checkout initialization, payment/order snapshots, server verification, signed webhook intake, idempotent access fulfillment, and pending-transaction reconciliation are implemented with test-mode separation. The learner subscription page shows configured plan benefits, active access grants, payment history, and printable receipts for confirmed transactions. Billing administrators can create draft plans, attach entitlement keys and prices, publish complete offers, pause sales, and edit prices. Editing a price already referenced by an order creates a replacement price so existing order terms remain unchanged. `ExamPilotPricingSeeder` supplies starter NGN offers: Study Pass at ₦1,500/month and ₦3,500/3 months (both grant `mock_exams`), plus AI credit packs of 100/300/1,000 for ₦500/₦1,200/₦3,500. Re-running the seeder does not overwrite existing catalog edits. Subscription periods currently expire without automatic renewal; learners must purchase again. Basic past-question practice is free; starting a timed mock exam requires the `mock_exams` entitlement, while an attempt already started can still be finished and reviewed if access expires. Refund/chargeback handling and production launch configuration remain open.

### Tasks

- [x] Implement time-bounded user entitlement records and a server-side access resolver.
- [x] Add a permission-protected, draft-first plan catalog with entitlement and price configuration.
- [x] Enforce the confirmed `mock_exams` entitlement at timed exam start while allowing active attempts to finish.
- [x] Seed approved starter subscription and AI credit offers, and allow billing administrators to edit prices safely.
- [ ] Finalize the broader free/paid feature matrix and validate starter prices against operating costs and student research.
- [x] Implement products, prices, orders, payment attempts, provider references, and transaction states.
- [x] Initiate payment server-side and store internal references before redirecting.
- [x] Verify transactions using Paystack's server-side verification API.
- [x] Validate amount, currency, reference, customer identity, environment, and final status.
- [x] Implement signed webhook verification and idempotent event processing.
- [x] Add a scheduled reconciliation command for pending transactions.
- [ ] Handle failure, pending, expiry, cancellation, refund, and chargeback states end to end.
- [x] Grant entitlements only after server-verified payment, using a purchase-time entitlement snapshot.
- [x] Add receipts/payment history without exposing sensitive provider data.
- [ ] Add audit records for manual adjustments and refunds.
- [x] Test duplicate and invalid-signature webhook scenarios, provider amount mismatch, and idempotent fulfillment.
- [ ] Add operational tests and workflows for delayed/out-of-order provider events, refunds, and chargebacks.

### Deliverables

- Payment-provider adapter.
- Orders and payments module.
- Entitlement service.
- Webhook handler and reconciliation job.
- Payment audit and support workflow.

### Acceptance criteria

- A browser redirect or client request alone can never grant paid access.
- Invalid signatures and mismatched amounts grant no entitlement.
- Replayed events do not create duplicate grants.
- The system can reconcile internal records with the provider.
- Payment secrets remain server-side.
- Test/sandbox mode is clearly separated from production.

**Release gate:** do not launch paid plans until the payment lifecycle has passed negative-path and reconciliation tests.

---

## 12. Phase 7 — AI foundation and credit ledger

**Implementation progress:** Gemini is the confirmed AI provider. A provider contract and Gemini REST adapter, disabled-by-default provider switch, safe request/usage records, source permission checks, configurable usage limits, and an append-only credit ledger with atomic grant/reserve/settle/release operations are in place. Topic lessons, question solutions, and follow-up replies reserve credits before dispatch, run through a database queue, and charge only after a successful response; encrypted prompt payloads are deleted after processing or on expiry. Question-image OCR also uses a database queue, private temporary image storage, owner-scoped status pages, and expiring recognized text. Learners can view balances and ledger activity; verified Paystack purchases grant configured `ai.credits` packs exactly once per order item. Partner question content is not included in topic prompts. The feature remains disabled pending server-side Gemini configuration and approved operating policy; deeper evaluation remains future work.

### Tasks

- [ ] Define AI task types, response schemas, model/provider routing, and published credit policy.
- [x] Build the first bounded topic-tutor generation flow and learner interface.
- [x] Show learner credit balance/history and grant configured credit packs only after verified payment.
- [x] Collect request-linked learner ratings and issue categories without storing prompt or response text.
- [x] Implement provider abstraction so application modules do not depend on one provider's raw API shape.
- [x] Create AI request records with user, task, status, provider/model, timestamps, usage/cost metadata, and safe error classification.
- [x] Implement an append-only credit ledger and account balance/reconciliation logic.
- [x] Reserve credits atomically before expensive requests.
- [x] Add idempotency keys and concurrency protection to credit operations.
- [x] Release or settle reservations safely after a request completes or fails.
- [x] Add configurable per-user, per-day, per-minute, concurrency, and platform request limits.
- [x] Add queue jobs for topic lessons, question solutions, follow-ups, and OCR with one attempt, bounded timeouts, failed-job recording, and expired-payload cleanup.
- [x] Add a provider kill switch through the disabled-by-default AI setting.
- [ ] Establish privacy and retention settings for prompts, images, and responses.
- [ ] Test provider timeout, malformed response, retry, duplicate job, and simultaneous-request cases.

### Deliverables

- AI provider adapter.
- AI request lifecycle.
- Credit ledger and reservation/settlement services.
- Queue processing and usage dashboard.
- Cost controls and emergency kill switch.

### Acceptance criteria

- A client cannot change its own balance or charge amount.
- Concurrent requests cannot spend the same credits twice.
- Retries cannot double-charge or double-refund.
- AI failures return safe messages and follow a documented credit policy.
- Provider usage and internal credit records can be reconciled.
- Expensive AI operations cannot run without configured limits.

---

## 13. Phase 8 — AI tutor features

Implement the AI features in the following order. Each feature should be behind a feature flag until its quality, cost, privacy, and abuse tests pass.

### 8.1 Explain an existing MCQ

- Retrieve the authorized question and approved explanation.
- Prefer verified source content over generated content.
- If generation is necessary, validate the response and label it as AI-generated.
- Avoid exposing answer keys prematurely during a live mock exam.

**Acceptance criteria:** answer explanations are tied to the correct question/version, safe to render, and visibly labelled according to verification status.

### 8.2 Theory-question assistance

- Accept a question and optional student attempt.
- Return a structured answer, key points, step-by-step educational explanation, and revision notes as defined by the product schema.
- Use a rubric where available and clearly state uncertainty or source limitations.
- Avoid presenting generated marking guidance as an official marking scheme unless verified and authorized.

**Acceptance criteria:** response schema is validated; generated material is labelled; unsupported certainty is avoided; prompts and output are not rendered as executable HTML.

### 8.3 Image question solving

- Accept only supported image formats and bounded dimensions/file sizes.
- Store uploads privately and process asynchronously where possible.
- Normalize images and remove unnecessary metadata.
- Apply upload limits, processing timeouts, and retention/deletion rules.
- Show the user a safe error when OCR or image understanding fails.

**Acceptance criteria:** spoofed, oversized, malformed, and unauthorized files are rejected; private images are not directly public; failures do not create unintended charges.

### 8.4 Topic tutor and generated practice

- Retrieve approved learning material for the requested topic.
- Restrict generated question volume and cost.
- Validate question/option/answer schemas and avoid duplicates where practical.
- Mark generated questions as AI-generated and keep them separate from official past questions.
- Offer a feedback/report mechanism.

**Acceptance criteria:** generated questions cannot be mistaken for official past questions; output is schema-validated; provider and credit limits are enforced.

---

## 14. Phase 9 — PWA and offline practice

### Tasks

- [x] Configure manifest, icons, install experience, and service worker.
- [x] Define explicit caching rules for the offline fallback and public static assets; approved content packs remain separate.
- [x] Exclude authenticated/private responses, secrets, payment pages, and admin pages from shared caching.
- [x] Implement user-scoped IndexedDB storage for eligible practice packs and answers only.
- [x] Define 14-day pack expiry, schema versioning, and explicit source offline-use rights.
- [x] Queue offline answer submissions with unique client operation IDs.
- [x] Revalidate ownership, question version, session rules, and current rights during sync.
- [x] Handle duplicate sync requests idempotently and return conflicts for reused IDs with changed payloads.
- [x] Clear private local data on logout and remove packs belonging to a different signed-in account.
- [x] Explain shared-device privacy limitations to users.
- [ ] Test intermittent connectivity, browser restart, quota exhaustion, logout, account switching, and duplicate sync.

### Deliverables

- Installable PWA.
- Approved offline practice packs.
- Offline response queue and sync process.
- Conflict/error UI.

### Acceptance criteria

- Offline data cannot independently grant credits, subscriptions, or authoritative results.
- Repeated syncs do not duplicate submissions.
- Private API responses are not accidentally cached for the next user of a shared device.
- Only content approved for offline use is packaged.

---

## 15. Phase 10 — School and teacher tools

### Tasks

- [ ] Implement school records, membership, classes, teacher assignments, and student enrollment.
- [ ] Define a permission matrix for school owner/admin, teacher, and student.
- [ ] Enforce tenant scope in all queries, policies, reports, exports, and file downloads.
- [ ] Implement invitations or enrollment codes with expiry and usage limits if needed.
- [ ] Build assignments, due dates, submission rules, and teacher feedback.
- [ ] Add class-level progress reports with minimal necessary data.
- [ ] Add audit logs for staff access and exports.
- [ ] Test two or more schools with deliberate cross-tenant attack cases.
- [ ] Define school data retention and offboarding behavior.

### Deliverables

- School onboarding and membership.
- Class/teacher tools.
- Assignment and reporting workflows.
- Tenant-isolation regression suite.

### Acceptance criteria

- A school user cannot access another school's data by changing identifiers or API payloads.
- Teachers see only assigned classes and permitted records.
- Offboarded staff lose access promptly.
- Reports avoid exposing unrelated student data.

**Release gate:** do not enable school features until cross-tenant authorization tests pass.

---

## 16. Phase 11 — Admin operations and content quality

Some admin features are required earlier; this phase completes operational maturity.

### Tasks

- [ ] Implement dashboards for users, content status, imports, payments, AI usage, and errors.
- [ ] Separate permissions for content review, support, finance, and system administration.
- [x] Add secure audit views with filters and export controls.
- [x] Add question correction/dispute handling and revision history, including reviewed correction rollback and audited retirement.
- [x] Add duplicate and missing-metadata reports.
- [x] Add controlled bulk import/export workflows.
- [ ] Require reasons for manual payment, entitlement, or credit adjustments.
- [x] Add alerts for suspicious activity, provider spend spikes, and repeated import errors.
- [x] Document staff onboarding, offboarding, and periodic access review.

### Acceptance criteria

- Every high-risk admin action has an authorized actor and an audit event.
- Staff cannot perform actions outside their assigned permission.
- Bulk changes can be reviewed and traced to an import batch or administrator.
- Sensitive exports are restricted and retained only as long as needed.

---

## 17. Phase 12 — Security, performance, and accessibility hardening

### Security tasks

- [ ] Complete the security launch gates from `security.md`.
- [ ] Review every private route for authentication and object-level authorization.
- [ ] Test SQL injection, XSS, CSRF, IDOR, mass assignment, open redirects, and unsafe uploads.
- [ ] Test webhook signatures, replay handling, and payment reconciliation.
- [ ] Test credit concurrency and idempotency under parallel requests.
- [ ] Test prompt injection and invalid AI outputs.
- [x] Provide a learner feedback/report flow for completed AI tutor lessons.
- [ ] Verify secret files, logs, and backups are not web-accessible.
- [x] Review locked Composer and npm dependencies with their audit tools; no known advisories were reported.
- [x] Require TOTP MFA for administrator sign-in, encrypt authenticator secrets, and provide hashed one-time recovery codes.
- [x] Test first-time MFA enrollment, TOTP sign-in, replay rejection, recovery-code use, step-up verification and expiry, staff-role authorization, audit records, and admin session revocation.
- [ ] Run a backup restore drill.
- [ ] Conduct an independent security review appropriate to the launch risk.

### Performance tasks

- [ ] Add indexes based on actual query patterns.
- [x] Add composite audit-log indexes for newest-first browsing and event/date filtering; use index-friendly date ranges.
- [x] Add a user/creation-time index for learner practice history and recent-session queries.
- [x] Align the question catalogue composite index with published practice selection by subject, status, type, and optional year.
- [ ] Review N+1 queries and expensive dashboard aggregates.
- [x] Consolidate admin dashboard question and payment metrics into one aggregate query per table.
- [x] Reuse the bounded daily aggregate for admin OCR period and today totals instead of running separate aggregate queries.
- [x] Replace the student dashboard's full subject eager load with per-exam active-subject counts.
- [x] Paginate AI tutor conversation history in 50-message chunks without counting the full message history.
- [x] Sort the question editor's active exam-subject options in SQL instead of materializing and sorting the collection in PHP.
- [x] Move question-image OCR to a database queue; keep uploads private, delete them after processing, and expire recognized text after 30 minutes.
- [x] Bound OCR worker execution to one attempt with a 70-second timeout and durable failed-job recording.
- [ ] Use pagination and limits for question browsing and admin lists.
- [ ] Cache only data that is safe to cache and can be invalidated correctly.
- [x] Move topic lessons, question solving, follow-ups, and question-image OCR out of synchronous HTTP requests.
- [ ] Measure queue time, database load, and provider latency.
- [ ] Test realistic concurrency and establish initial performance budgets.

### Accessibility and usability tasks

- [ ] Ensure forms have labels, validation messages, and keyboard access.
- [ ] Maintain readable contrast and responsive layouts.
- [ ] Use clear language for timer, answer status, payment status, and AI uncertainty.
- [ ] Provide loading, empty, error, retry, and offline states.
- [ ] Test common mobile screen sizes and slower network conditions.
- [ ] Avoid communicating correctness only through color.

### Acceptance criteria

- No unresolved critical/high security findings remain at launch.
- Core practice and payment flows meet agreed performance targets.
- The main learning workflow is usable on common mobile browsers.
- Errors are understandable without exposing sensitive implementation details.

---

## 18. Phase 13 — Launch rehearsal and production release

### Pre-launch rehearsal

- [ ] Deploy to staging using the documented production process.
- [ ] Run all migrations from a clean database snapshot.
- [ ] Verify scheduled jobs and queue processing.
- [ ] Run payment sandbox flows: success, failure, pending, duplicate callback, invalid callback, and reconciliation.
- [ ] Run AI tests with provider limits and kill switch enabled.
- [ ] Test account recovery and privileged MFA.
- [ ] Restore a backup to a separate environment and verify integrity.
- [ ] Confirm email delivery and domain authentication where configured.
- [ ] Confirm privacy notice, terms, pricing, refund policy, and content-rights procedures.
- [ ] Train staff on support escalation and incident response.
- [ ] Prepare a rollback plan and release announcement.

### Staged rollout

1. Internal test accounts.
2. Small invited pilot group.
3. Limited public access with conservative AI and payment limits.
4. Wider public access after monitoring and support review.

### Acceptance criteria

- Critical user journeys pass on production-like staging.
- Payment and credit records reconcile.
- Backups and rollback are available.
- Monitoring and support ownership are active.
- No launch gate is marked incomplete without a documented risk decision and compensating control.

---

## 19. Suggested Laravel module structure

Adapt the exact namespace and folder layout to the chosen Laravel version. Keep domain logic out of Blade views and avoid overengineering separate services too early.

```text
app/
  Domain/
    Identity/
    Examinations/
    QuestionBank/
    Practice/
    Billing/
    Entitlements/
    Credits/
    AI/
    Schools/
    Audit/
  Http/
    Controllers/
    Middleware/
    Requests/
    Resources/
  Jobs/
  Models/
  Policies/
  Rules/
  Services/
  Support/
database/
  migrations/
  factories/
  seeders/
resources/
  views/
    layouts/
    components/
    auth/
    student/
    examinations/
    practice/
    results/
    ai/
    billing/
    admin/
    schools/
  css/
  js/
routes/
  web.php
  api.php
tests/
  Feature/
  Unit/
```

A modular monolith does not require every module to have a large custom framework. Start with clear responsibilities, policies, Form Requests, services, jobs, and tests; split infrastructure only when scale or isolation needs justify it.

---

## 20. Suggested migration and build order

The detailed batch definitions and database verification rules are in [`database-migration-plan.md`](database-migration-plan.md). Keep migrations small and implement only the batches needed for the current release.

| Roadmap milestone/release | Database migration batches | Scope note |
|---|---|---|
| M1–M2: foundation and identity | 00–02 | Laravel baseline, roles/permissions, consent, audit and security events |
| M3–M4: question bank and practice MVP | 03–08 | Catalogue, rights/provenance, question versions, assets, practice and progress |
| MVP content operations | Core workflow in 04–06; optional extensions in 17 | Draft/review/publish, source/rights checks, and basic correction/reporting must ship for MVP. Bulk import tooling and expanded editorial reporting may follow. |
| Release 2: paid learning | 09–10 | Products, entitlements, orders, payment events, reconciliation |
| Release 2: exam simulator | 13 | Mock blueprint/session schema; depends on practice MVP, can be built alongside billing |
| Release 3: AI tutor | 11–12 | AI requests/usage then credit accounts and ledger; only add credit dependencies if monetization uses credits |
| Release 4: PWA/offline | 14 | Devices, rights-checked packs, idempotent synchronization |
| Release 5: schools | 15–16 | Tenant memberships, classes, assignments and reports |
| Cross-cutting, when needed | 18–19 | Notifications/support and measured production-performance changes |

Apply the migration plan's batch gates and the roadmap's product release gates together. A database batch being complete does not by itself authorize a feature launch.

Use foreign keys and unique constraints for critical integrity rules. Avoid implementing a second mutable source of truth for payments or credits without reconciliation.

---

## 21. API and UI implementation order

**Current implementation note:** M3 includes role-gated source intake and rights review, private question drafts, topic catalogue and tagging, independent answer and explanation verification for ExamPilot's local bank, rights-checked publication, learner reports, and staff triage. Learner past-question search now queries enabled, rights-approved APIs only and presents their results in one source-neutral search interface; it does not search the ExamPilot local bank. Provider-returned answer keys are used for server-side scoring and displayed as verified after submission, without manual ExamPilot review. Search data is cached for 15 minutes and attempts for up to 120 minutes, scoped to the learner, and excluded from the local bank and permanent progress history. The local content workflow remains available to authorized content administrators. Remaining release gates are listed in `docs/production-runbook.md`.

### First-party web routes

Build server-rendered Blade pages for:
- Public home, features, pricing, and help.
- Registration, login, recovery, and profile.
- Exam/subject/year catalogue and question search.
- Practice session, answer submission, results, and history.
- Student dashboard.
- Content administration and review.
- Payment checkout/status/history.
- AI tutor and request history.
- School/class workflows only in the school phase.

### API families

Implement versioned endpoints only where the frontend, PWA, or integration needs them. Keep route names aligned with the architecture document.

- `/api/v1/auth`
- `/api/v1/exams`
- `/api/v1/subjects`
- `/api/v1/questions`
- `/api/v1/practice-sessions`
- `/api/v1/results`
- `/api/v1/ai`
- `/api/v1/billing`
- `/api/v1/offline`
- `/api/v1/schools`

For each endpoint document authentication, authorization, validation, rate limit, request/response schema, idempotency behavior, and expected error cases. Do not build endpoints merely to duplicate a Blade page without a clear need.

---

## 22. Testing strategy

### Unit tests

Use for isolated domain rules such as scoring, entitlement state transitions, credit calculations, plan limits, question validation, and AI response schema validation.

### Feature tests

Use for HTTP routes, authentication, policies, payment webhooks, uploads, session lifecycle, user ownership, and school tenant boundaries.

### Integration tests

Use provider sandbox environments or controlled fakes for payment and AI integrations. Ensure test doubles cannot accidentally run against production credentials.

### Essential regression scenarios

- User A cannot view User B's session, result, AI conversation, or uploaded image.
- A client cannot change roles, prices, balances, payment status, or verification state.
- Duplicate payment events do not grant duplicate entitlements.
- Invalid payment amount/currency/reference grants no access.
- Parallel AI requests cannot overspend credits.
- Provider timeout and retry cannot double-charge.
- AI output with invalid schema or malicious markup is rejected/safely rendered.
- Upload MIME spoofing and oversized images are rejected.
- A school member cannot access another school's classes or reports.
- Offline sync retries do not duplicate authoritative submissions.
- A question's verification status and source metadata remain consistent through edits and imports.
- Logout, password reset, and role changes invalidate relevant sessions/tokens.

---

## 23. Environments and deployment

### Local development

- Use synthetic data and provider test keys.
- Never copy production `.env` into local development.
- Use predictable setup commands and documented seeders.
- Keep test uploads and queues isolated.

### Staging

- Mirror production architecture as closely as practical.
- Use separate database, storage, mail, payment, and AI credentials.
- Avoid production student data; use anonymized/synthetic records.
- Test migrations, queue behavior, webhooks, and restore procedures.

### Production

- `APP_DEBUG=false`, HTTPS enforced, restricted secrets, protected file storage, and least-privilege database access.
- Scheduled jobs and queues configured and monitored.
- Private uploads cannot be served without authorization.
- Backups stored outside the main hosting failure domain where possible.
- Deploy reviewed code from a known revision.
- Run migrations as a controlled release step and keep a recovery plan.
- Monitor errors, payment reconciliation, AI spend, queue failures, and backup status.

### Shared-hosting constraints

Before committing to cPanel for production, verify:
- Supported PHP version and required extensions.
- Composer install/build workflow.
- Ability to keep the project and private storage outside the web root.
- Cron frequency and reliability.
- Whether persistent queue workers are supported.
- Database size, connections, and performance limits.
- Outbound network restrictions and TLS behavior.
- Backup retention and off-site export options.
- Logs, monitoring, and secret protection.

If the host cannot reliably run queues, use a managed queue/worker or an alternative deployment for AI/OCR tasks. Do not keep expensive AI requests running inside ordinary page requests as a workaround.

---

## 24. Project management and definition of done

Every task should include:
- User story or clear technical purpose.
- Acceptance criteria.
- Database/API/UI impact.
- Authorization and privacy review.
- Failure and retry behavior.
- Tests and documentation.
- Migration and rollback considerations where applicable.
- Monitoring or audit needs for sensitive workflows.

A task is not complete merely because the happy path works in the browser.

### Priority levels

- **P0 — Launch blocker:** authentication bypass, cross-user data access, payment/credit integrity failure, exposed secrets, unsafe private uploads, critical data loss.
- **P1 — Required for release:** core question workflow, correct scoring, account recovery, source/rights tracking, reliable backup, admin permissions.
- **P2 — Important improvement:** deeper analytics, richer reporting, advanced offline behavior, content moderation automation.
- **P3 — Later enhancement:** features not required for a safe and useful first release.

---

## 25. Initial milestone board

Use this as the first high-level board; split each line into implementation tickets after the repository and scope are confirmed.

| Milestone | Main outcome | Depends on | Exit condition |
|---|---|---|---|
| M0: Decisions | Scope, providers, content rights, hosting constraints | None | Decision log approved |
| M1: Foundation | Laravel, UI shell, environments, CI | M0 | Clean setup and tests pass |
| M2: Identity | Auth, roles, policies, audit baseline | M1 | Cross-user access tests pass |
| M3: Question bank | Catalogue, content workflow, search, initial question entry | M2 | Reviewed questions can be published safely |
| M4: Practice | Sessions, scoring, results, dashboard | M3 | Practice lifecycle tests pass |
| M5: Mock exams | Timers, finalization, exam review | M4 | Server-authoritative timed exam works |
| M6: Billing | Payments, webhooks, entitlements | M2, M1 | Reconciliation and replay tests pass |
| M7: AI foundation | Provider adapter, usage tracking, budgets, queues, optional credit ledger | M2, M3; M6 only if AI credits are sold | Concurrency and failure tests pass |
| M8: AI tutor | MCQ, theory, image, topic workflows | M7 | Quality, privacy, and cost gates pass |
| M9: PWA | Install, offline packs, safe sync | M4 | Offline sync and account-switch tests pass |
| M10: Schools | Tenant-scoped classes and assignments | M2, M4 | Cross-school tests pass |
| M11: Hardening | Security, performance, accessibility | Relevant phases | No unresolved critical/high launch findings |
| M12: Launch | Staged release, monitoring, support | M11 | Operational launch checklist complete |

---

## 26. Decisions still requiring confirmation

Before detailed implementation tickets are created, confirm:
- Exact first-release exam bodies, subjects, and question types.
- Initial free/paid feature split and price points.
- Payment provider and currency/country handling.
- AI provider(s), supported image formats, and initial task/model routing.
- Credit pricing, reservation/refund policy, and budget ceilings.
- Authentication method and privileged MFA.
- First-release school functionality: defer entirely or include a small foundation.
- Content rights and provenance requirements for each source.
- Data retention/deletion periods and applicable privacy obligations.
- Target hosting plan and whether persistent queues/off-site backups are available.
- Initial service-level and performance targets.
- Who reviews question accuracy and approves publication.

---

## 27. Recommended next development action

Start with **Milestone M0 and M1**, then implement identity and the question bank. Follow `database-migration-plan.md` batches 00–08 for the MVP schema; do not begin by importing thousands of unverified questions or building later-release AI, payment, offline, or school schemas first.

The first concrete coding sprint should produce:
1. A working Laravel repository and environment setup.
2. The schema crosswalk in `database-migration-plan.md` reconciled with `database.md` and this roadmap.
3. Authentication and authorization foundations.
4. The examination catalogue and question-bank schema.
5. A small, rights-cleared sample content set.
6. Automated tests for ownership, roles, question publication, and scoring foundations.

After that, build the complete practice flow from question selection to result review. This gives ExamPilot a useful learning product before adding paid plans, AI usage costs, offline synchronization, and school complexity.
