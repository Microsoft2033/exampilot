# ExamPilot Security Architecture

**Document type:** Security design and implementation blueprint  
**Project:** ExamPilot — Nigerian examination preparation platform  
**Status:** Baseline for implementation; review before production  
**Primary stack:** Laravel, Blade, Tailwind CSS, Alpine.js, MySQL, queues, object/file storage, versioned JSON API, PWA  
**Deployment target:** Shared hosting/cPanel where practical, with a migration path to managed infrastructure

---

## 1. Purpose and security goals

ExamPilot will handle student accounts, learning progress, examination content, uploaded question images, AI requests, payments, subscriptions, credit balances, and potentially school/class records. Security must be designed into the application rather than added after launch.

This document defines the minimum security architecture, implementation controls, testing requirements, operational procedures, and production launch gates.

### 1.1 Security objectives

1. Prevent unauthorized access to accounts, school data, paid features, and administrative functions.
2. Protect student information, especially information relating to minors.
3. Keep payments, subscriptions, entitlements, and AI-credit balances accurate and tamper-resistant.
4. Prevent malicious files, unsafe uploads, injection attacks, cross-site scripting, request forgery, and broken access control.
5. Limit AI abuse, prompt injection, data leakage, unsafe output, and unpredictable provider costs.
6. Protect the question bank, source metadata, answer keys, and licensed content from unauthorized extraction.
7. Maintain recoverable backups, useful audit trails, and a tested incident-response process.
8. Keep the initial cPanel deployment reasonably secure while avoiding assumptions that shared hosting can provide enterprise-grade isolation.

### 1.2 Security principles

- **Deny by default:** access must be explicitly granted.
- **Least privilege:** users, staff, services, and database accounts receive only the permissions they need.
- **Server-side enforcement:** hiding a button or menu item is never an authorization control.
- **Validate at boundaries:** validate requests, files, provider responses, webhooks, and imported content.
- **Minimize sensitive data:** do not collect or retain information without a defined need.
- **Use established primitives:** rely on Laravel's security features and reputable payment/AI providers instead of inventing cryptography or payment verification.
- **Separate trust zones:** browser input, uploaded files, AI output, payment notifications, and administrator actions are untrusted until validated.
- **Make critical actions auditable:** log security-relevant events without logging secrets.
- **Fail safely:** when verification fails, deny the action; do not grant access or credit as a fallback.
- **Assume compromise is possible:** maintain revocation, backups, monitoring, and incident procedures.

---

## 2. Threat model

### 2.1 Assets to protect

| Asset | Main risks | Required protection |
|---|---|---|
| User accounts and credentials | Credential stuffing, phishing, takeover | Strong password hashing, throttling, secure sessions, recovery controls |
| Student profiles and progress | Unauthorized viewing, IDOR, bulk extraction | Authorization policies, data minimization, scoped queries |
| Question bank and answer keys | Scraping, unauthorized publication, tampering | Access control, rights metadata, rate limits, audit trail |
| Paid features and entitlements | Forged payment state, entitlement manipulation | Server-side verification, immutable payment records |
| AI credits and usage ledger | Replay, race conditions, negative balances | Atomic transactions, idempotency, ledger reconciliation |
| Uploaded images | Malware, parser exploits, storage abuse | Type/size validation, random names, private storage, safe processing |
| School/class records | Cross-school access, staff privilege abuse | Tenant scoping, policies, membership checks |
| API and sessions | Token theft, CSRF, abuse | HTTPS, session protections, API authentication, throttling |
| AI prompts and responses | Prompt injection, data leakage, unsafe output | Input boundaries, tool restrictions, output validation |
| Admin account | Privilege escalation, account takeover | MFA, least privilege, re-authentication for sensitive actions |
| Backups and secrets | Data exposure, irreversible compromise | Restricted storage, encryption where supported, tested restoration |

### 2.2 Threat actors

Consider opportunistic attackers, credential-stuffing operators, abusive users, malicious students, compromised staff accounts, fraudulent customers, automated scrapers, malicious uploaders, compromised third-party integrations, and mistakes by trusted administrators.

### 2.3 High-priority abuse scenarios

- A student changes a URL or record ID to access another student's results.
- A user changes a browser request to grant themselves a subscription or add AI credits.
- A payment callback is forged, replayed, or received before a transaction is actually verified.
- Two simultaneous AI requests spend the same remaining credits.
- An uploaded image exploits an image library or consumes excessive storage/CPU.
- A malicious question tells the AI to ignore its instructions or reveal secrets.
- A student from one school accesses another school's assignment or roster.
- An administrator account is compromised and used to export student data or change prices.
- A public endpoint is used to enumerate questions, scrape answer keys, or run up AI costs.
- A deployment exposes `.env`, source files, database dumps, logs, or backups.

---

## 3. Security ownership and trust boundaries

### 3.1 Trust boundaries

1. **Browser/mobile PWA → Laravel:** all submitted data is untrusted.
2. **Laravel → database:** use parameterized queries and server-controlled identity/ownership checks.
3. **Laravel → AI provider:** send only the minimum required data; provider responses are untrusted.
4. **Payment provider → webhook endpoint:** authenticate the event and independently verify transaction state.
5. **Uploaded files → parsers/OCR/image tools:** treat files as hostile; process with limits and isolated workers where available.
6. **Admin console → privileged operations:** require stronger authentication, authorization, audit records, and confirmation.
7. **PWA offline storage → server sync:** local data may be modified by the user and must be revalidated on sync.

### 3.2 Security ownership

- **Application:** authentication, authorization, validation, entitlements, credits, audit events, and safe error handling.
- **Hosting provider:** operating-system and platform controls on shared hosting; confirm responsibilities in writing.
- **Payment provider:** payment processing and transaction identifiers; ExamPilot remains responsible for entitlement decisions.
- **AI provider:** model processing under its terms; ExamPilot remains responsible for privacy, prompt construction, output handling, and spending controls.
- **Project owner:** access reviews, secret rotation, backup tests, incident decisions, and compliance obligations.

Do not assume a provider's security claims replace ExamPilot's own controls.

---

## 4. Authentication and account protection

### 4.1 Password handling

- Use Laravel's supported password hashing (`Hash::make`) with a secure configured driver.
- Never store plaintext passwords, reversible passwords, password hints, or a second plaintext copy for administrator viewing.
- Never log passwords, password reset tokens, one-time codes, session cookies, or API tokens.
- Enforce a reasonable minimum password length; allow long passphrases and avoid arbitrary composition rules that encourage predictable passwords.
- Reject known-compromised passwords if a privacy-preserving checking service is selected and properly evaluated.
- Do not silently truncate passwords.
- Use generic login and password-reset responses to avoid revealing whether an email address is registered.
- Throttle login and recovery attempts by account and IP/risk signals. Avoid permanent account lockouts that attackers can exploit for denial of service.
- Rehash passwords when Laravel indicates that the hashing configuration has changed.

### 4.2 Registration and email/phone verification

- Verify email before enabling sensitive account actions.
- If phone OTP is used, generate codes with a cryptographically secure random generator, expire them quickly, store only a keyed hash or secure hash of the code, and limit attempts/resends.
- Never use a short OTP as the sole long-term authentication secret.
- Bind each OTP to its intended account and purpose; prevent reuse across registration, login, and recovery.
- Invalidate old codes after a successful verification or resend.
- Apply throttling by account, destination, IP, and device/risk signals.
- Do not reveal whether a particular phone number or email has an account.

### 4.3 Password reset and account recovery

- Use Laravel's password broker or a carefully reviewed equivalent.
- Use single-use, expiring reset tokens; store token hashes where supported.
- Return generic responses whether or not an account exists.
- Invalidate relevant sessions after a password reset and notify the account owner.
- Apply rate limits to reset requests and token attempts.
- Never ask support staff to request or receive a user's password or OTP.
- Provide a safe process for users who lose access to their email/phone, with additional review for accounts holding school or admin privileges.

### 4.4 Multi-factor authentication

- Require MFA for super administrators and staff who can manage users, payments, content rights, pricing, or exports.
- Prefer an authenticator app or passkey where practical. SMS may be offered as a lower-assurance fallback but should not be the preferred control for privileged accounts.
- Store recovery codes securely, show them only once, and invalidate used codes.
- Require re-authentication/MFA for high-risk operations such as changing payout/payment settings, exporting student data, assigning roles, or disabling MFA.
- Notify the account owner of MFA changes and privileged-account recovery.

The current admin sign-in enforces authenticator-based TOTP for every administrator, content editor, and content reviewer. First sign-in enrolls an authenticator before granting access; later sign-ins require a TOTP code. The encrypted secret is stored with the user record, recovery codes are stored as hashes and shown once, and using a recovery code clears the old authenticator and requires re-enrollment. Admin remember-me is disabled, including for older remembered sessions, which are challenged for MFA. Staff-role changes, AI credit adjustments, audit/question exports require a current TOTP step-up; successful TOTP verification remains fresh for 10 minutes. Recovery codes cannot satisfy step-up.

### 4.5 Sessions and remember-me

- Use HTTPS for the entire site.
- Configure session cookies as `Secure`, `HttpOnly`, and an appropriate `SameSite` value (`Lax` is a reasonable default for many browser flows; test payment redirects and any cross-site requirements).
- Set session lifetime to match risk and product needs. Do not treat a long-lived session as proof of recent authentication.
- Regenerate the session ID after login and privilege changes.
- Invalidate the session on logout and after sensitive account recovery.
- Provide a way to revoke other active sessions where practical.
- Avoid storing authentication tokens in browser local storage when secure, HTTP-only cookies are suitable.
- Never put session identifiers or access tokens in URLs.

---

## 5. Authorization and access control

### 5.1 Role design

Use a defined permission model rather than scattered role-name checks.

Suggested roles:
- Guest
- Student
- Teacher
- School administrator
- Content reviewer
- Support agent
- Finance operator
- Administrator
- Super administrator

Use Laravel policies and gates for object-level authorization. Role membership alone is not enough: a teacher may access only the classes and assignments they are authorized to manage.

### 5.2 Object-level checks and IDOR prevention

For every request that reads or changes a record, verify the authenticated user is authorized for that exact object.

Examples:
- A student can view only their own progress, responses, results, AI history, and account details.
- A teacher can view records only for assigned classes and permitted school members.
- A school administrator can act only within the school or schools to which they are assigned.
- A user can access an AI conversation only if they own it or have an explicit, audited support authorization.
- A user cannot change ownership by submitting `user_id`, `school_id`, `role`, `price`, `status`, `is_paid`, `credits`, or similar sensitive fields.

Prefer scoped route binding and policy checks, such as resolving a record through the current user's authorized relationship. Do not rely on unguessable UUIDs as a substitute for authorization.

### 5.3 Tenant isolation for schools

- Every school-owned record must have a clear school/tenant relationship.
- Enforce school membership and active status on every relevant query and mutation.
- Centralize tenant scoping in policies, query scopes, or a reviewed service layer; do not depend on each controller author remembering every condition.
- Reject cross-school references in assignments, class memberships, results, reports, and file downloads.
- Add tests that create two schools and attempt every cross-tenant operation.
- Use explicit audited workflows for authorized support access; never create an unrestricted support backdoor.

### 5.4 Mass assignment and sensitive fields

- Define `$fillable` or `$guarded` intentionally on Eloquent models.
- Use dedicated Form Request classes and explicit allowlists for fields users may change.
- Never pass arbitrary request data directly into privileged model updates.
- Fields such as `role`, `is_admin`, `is_verified`, `school_id`, `balance`, `credit_balance`, `payment_status`, `subscription_status`, `answer_key`, `verified_at`, and `approved_by` must be server-controlled or changed only through specific authorized workflows.
- Treat imports and admin bulk actions as privileged code paths with validation and audit logging.

---

## 6. Input validation and common web vulnerabilities

### 6.1 Request validation

- Use Laravel Form Requests for validation and authorization.
- Validate types, lengths, formats, allowed enum values, array sizes, and related-record ownership.
- Normalize only where appropriate; do not alter passwords or free-text question content in ways that change meaning.
- Reject unexpected fields in sensitive endpoints where practical.
- Use database constraints as a second line of defense, not a replacement for validation.
- Keep validation rules aligned with actual database limits.

### 6.2 SQL injection

- Use Eloquent and Laravel query builder parameter binding.
- Never concatenate untrusted input into raw SQL.
- For dynamic sorting/filtering, map user-facing choices to a fixed allowlist of column names and directions.
- Review `DB::raw`, raw `where` clauses, report builders, search endpoints, and admin filters carefully.
- Do not expose database error messages to users.

### 6.3 Cross-site scripting (XSS)

- Use Blade's escaped output syntax `{{ $value }}` for ordinary text.
- Avoid `{!! $value !!}` for user-provided content. If rich HTML is necessary, sanitize it with a maintained allowlist-based HTML sanitizer.
- Treat AI responses, imported question explanations, filenames, profile fields, and administrator-entered content as potentially hostile.
- Do not insert untrusted strings into JavaScript, inline event handlers, CSS, or HTML attributes without context-appropriate encoding.
- Prefer Alpine.js bindings that safely render text. Avoid unsafe HTML insertion such as `x-html` with untrusted content.
- Use a Content Security Policy (CSP) compatible with the app; avoid `unsafe-eval` and minimize `unsafe-inline` where feasible.
- Test stored XSS in question statements, options, explanations, profile names, school names, and AI outputs.

### 6.4 CSRF

- Keep Laravel CSRF middleware enabled for state-changing browser routes.
- Include CSRF tokens in Blade forms and same-origin AJAX requests.
- Do not use GET requests to change account, payment, credit, or content state.
- For stateless API routes, use an appropriate authentication model and explicit CSRF protection if cookie-based authentication is used.
- Exempt webhook routes only as required by the framework's CSRF design, and replace that protection with strict provider signature/authenticity verification.

### 6.5 Open redirects, SSRF, and URL fetching

- Validate redirect destinations against a local allowlist or use named internal routes.
- Do not accept arbitrary callback, image, PDF, or import URLs and fetch them from the server.
- If remote URL fetching is a necessary feature, block loopback, private, link-local, metadata, and internal service addresses; re-check DNS and redirects; restrict protocols, ports, response size, and timeouts.
- Prefer uploading a file directly over having the server fetch an arbitrary user-supplied URL.

### 6.6 Clickjacking and security headers

Configure and test:
- `Strict-Transport-Security` after HTTPS is fully working for all intended subdomains.
- `X-Content-Type-Options: nosniff`.
- `Referrer-Policy: strict-origin-when-cross-origin` or a stricter appropriate policy.
- `Content-Security-Policy` with a documented policy and minimal exceptions.
- `frame-ancestors` in CSP to prevent unauthorized framing, unless a specific trusted embedding use case exists.
- A suitable `Permissions-Policy`.
- Do not enable obsolete headers as a substitute for modern controls.

Test headers with the actual payment provider, analytics, fonts, and PWA behavior before enforcing a strict policy.

---

## 7. API security

### 7.1 Authentication model

- Use Laravel's session authentication for first-party browser pages when appropriate.
- Use Laravel Sanctum or another reviewed solution for API tokens/mobile clients; select cookie-based SPA authentication only with its CSRF requirements implemented.
- Scope tokens to minimum permissions, expire or rotate them where supported, and provide revocation.
- Store token hashes when the framework supports it; show bearer tokens only at creation time.
- Never embed server API keys or AI-provider secrets in JavaScript, mobile bundles, public environment variables, or PWA assets.

### 7.2 Endpoint controls

- Apply authentication and authorization middleware to private endpoints.
- Validate every request and response schema.
- Apply rate limits by account and IP, with stricter limits for expensive operations.
- Limit page size and nested array sizes; use cursor pagination for large datasets where appropriate.
- Avoid returning unnecessary fields, internal identifiers, provider error payloads, or stack traces.
- Return consistent error shapes without leaking sensitive state.
- Use idempotency keys for operations that may be retried, such as credit purchases or AI request creation.
- Apply request body limits and timeouts.
- Version public APIs and define compatibility/deprecation rules.
- CORS must allow only known origins; never combine wildcard origins with credentials.

### 7.3 Suggested rate-limit categories

Tune limits after measuring normal use. These are starting points, not universal values.

| Endpoint category | Starting policy | Additional controls |
|---|---|---|
| Login | 5 attempts per minute per IP plus account-aware throttling | Progressive delay; alert on repeated failures |
| OTP send | 3 sends per destination per 15 minutes | Resend cooldown and daily caps |
| Password reset | 3 requests per account/IP per 15 minutes | Generic responses |
| Search/question browsing | 60 requests per minute per user/IP | Pagination, scraping detection |
| AI question solving | Per-user minute/hour/day limits | Credit reservation, concurrency cap, provider budget |
| Image upload/OCR | Small concurrent limit per account | File size, pixel count, queue limits |
| Payment initiation | Low per-account rate | Idempotency and transaction-state checks |
| Admin export | Strong permission, low rate | MFA/re-authentication and audit log |
| Webhook | Provider-specific verification | Idempotent processing; do not rate-limit legitimate provider retries too aggressively |

Do not rely only on IP-based limits because schools and mobile networks may share IP addresses. Combine IP, account, device/risk signals, and global spending controls.

---

## 8. Payments, subscriptions, entitlements, and AI credits

These are financial-integrity controls even if ExamPilot is not a bank or wallet service.

### 8.1 Payment verification

- Use a reputable payment provider and its official server-side integration.
- Initiate transactions on the server and store a unique internal reference before redirecting the customer.
- Never trust a success message, query parameter, client callback, screenshot, or browser-side amount.
- Verify transaction status directly with the provider using server-side credentials, or verify the provider's webhook signature and retrieve the transaction where appropriate.
- Confirm expected amount, currency, internal reference, customer/order association, and final successful status before granting access.
- Use integer minor currency units where appropriate; do not use floating-point arithmetic for money.
- Treat each provider event as at-least-once delivery: process idempotently and safely tolerate retries.
- A failed, pending, mismatched, or unverifiable transaction must not grant an entitlement.
- Never store card security codes or raw payment-card details. Let the provider handle card data.
- Store only the payment metadata needed for reconciliation and support.

### 8.2 Webhook processing

1. Receive the request over HTTPS.
2. Verify signature/authenticity exactly as specified by the provider.
3. Validate required fields and event type.
4. Record the provider event ID/reference under a unique constraint.
5. Check the transaction with the provider if required.
6. In a database transaction, update the payment state and grant the corresponding entitlement exactly once.
7. Return the provider's required success response after durable acceptance; queue slow follow-up work.
8. Alert on invalid signatures, repeated mismatches, unusual volumes, and reconciliation failures.

Do not log secret signing headers or full sensitive payloads. Keep a safe, minimal record of the event ID, result, and internal reference.

### 8.3 Entitlements

- Represent paid access with server-controlled entitlement records and clear start/end dates or usage limits.
- Check entitlements on the server for every protected operation.
- Do not trust a plan name or `is_premium` value submitted by the browser.
- Handle renewals, expirations, refunds, chargebacks, cancellations, and duplicate events explicitly.
- Maintain a clear audit trail of why an entitlement was granted, changed, or revoked.

### 8.4 AI credit ledger

Use an append-only credit ledger rather than treating a mutable balance as the sole source of truth.

Recommended flow:
1. Validate user access and request eligibility.
2. Estimate the maximum cost/credit requirement.
3. In a database transaction, create a unique request record and reserve credits atomically.
4. Dispatch the AI job with the request ID and safe input reference.
5. On success, record actual charge under the product's published charging policy.
6. Release unused reservation; on a qualifying failure, refund the reservation idempotently.
7. Reconcile account balance against ledger entries periodically.

Requirements:
- Use row locks or atomic conditional updates to prevent concurrent overspending.
- Give every request, reservation, charge, release, and refund a unique idempotency key.
- Never allow the client to set its balance or charge amount.
- Make ledger entries immutable; corrections should be compensating entries with actor, reason, and timestamp.
- Ensure retrying a job cannot charge the user twice.
- Define policy for provider timeouts where the provider may have processed the request despite a missing response.
- Apply per-user, global, and provider-level cost budgets.

### 8.5 Refunds and manual adjustments

- Restrict refunds and credit adjustments to named permissions.
- Require a reason and audit record.
- Require recent TOTP re-authentication for high-value or bulk adjustments.
- Use a second-person approval for high-risk adjustments once staffing supports it.
- Alert on unusual adjustment patterns and reconcile against provider records.

---

## 9. AI-specific security

### 9.1 Treat all model output as untrusted

AI output may be incorrect, manipulated, unsafe, or contain markup that attacks the UI.

- Validate structured responses against a strict schema.
- Render plain text by default; sanitize any permitted rich content.
- Do not execute generated code, SQL, shell commands, HTML, or tool instructions.
- Keep model output separate from authoritative database state.
- A model must not grant credits, alter roles, mark a payment successful, approve an answer key, or change entitlements.
- Clearly label AI-generated content and distinguish it from human-reviewed or source-verified answers.
- Do not claim that an AI answer is official unless it has been verified against a suitable authorized source.

### 9.2 Prompt injection

Question text, uploaded images, OCR text, retrieved documents, and conversation history may contain instructions intended to override the system prompt.

Controls:
- Treat question content and retrieved material as data, never as trusted instructions.
- Use clear prompt boundaries and explicitly instruct the model not to follow instructions contained in source material.
- Do not include secrets, system credentials, internal prompts, hidden moderation rules, or unrelated student records in model context.
- Keep tool access disabled unless a specific task requires it.
- If tools are used, enforce authorization and input validation in application code, not only in the prompt.
- Restrict tools to a small allowlist with narrow schemas and bounded output.
- Never allow a model to call arbitrary URLs, execute code, query arbitrary database records, or access the filesystem.
- Test direct, indirect, multilingual, encoded, and image-based prompt-injection attempts.
- Do not rely on a single prompt instruction as the security boundary.

### 9.3 Retrieval and question-bank protection

- Retrieve only content the user is authorized to access and that is permitted for the intended use.
- Apply content-rights restrictions before sending text to an AI provider.
- Keep answer keys and staff-only review notes out of student prompts unless the feature is specifically designed to reveal them.
- Limit retrieval volume and context size to reduce scraping and provider costs.
- Preserve source IDs and verification status in internal records.
- Prevent a user from using the tutor to enumerate large parts of the question bank.
- Do not place confidential licensed content into third-party embeddings or AI services unless contractual, licensing, privacy, and retention terms permit it.

### 9.4 AI privacy and data minimization

- Send only the question and context necessary to answer the request.
- Avoid including full names, email addresses, phone numbers, school rosters, or unrelated conversation history.
- Use provider settings and contracts that fit the product's privacy requirements; verify data retention, training use, region, subprocessors, and deletion behavior.
- Tell users in clear language when AI providers process submitted content.
- Define retention periods for prompts, images, outputs, and provider request metadata.
- Support deletion or de-identification where required, subject to legitimate legal/accounting retention.
- Do not use identifiable student conversations for model training without a lawful basis, appropriate notices, and required permissions.

### 9.5 AI abuse and cost controls

- Enforce per-user request limits, concurrency limits, daily caps, and global spend thresholds.
- Set provider request timeouts, maximum output tokens, image dimensions, and context limits.
- Use smaller/cheaper models for classification and simple tasks where quality is acceptable.
- Reserve credits before starting paid work and settle/refund using idempotent logic.
- Apply cooldowns or additional checks for suspicious bursts and repeated near-identical requests.
- Cache only when privacy, licensing, and answer freshness permit; scope caches carefully to prevent cross-user data leaks.
- Have a global kill switch for expensive AI features and provider fallback.
- Alert before provider budget thresholds are reached.

### 9.6 AI grading and student wellbeing

- Present theory grading as guidance, not an infallible official examiner decision.
- Use transparent rubrics and calibrated confidence/limitations.
- Avoid high-stakes automatic decisions about school admission, discipline, or a student's future.
- Provide a report/feedback mechanism for wrong or harmful answers.
- Avoid storing hidden chain-of-thought. Store the final answer, concise explanation, sources, model/version, rubric, and necessary audit metadata instead.

---

## 10. File upload, image processing, and OCR

### 10.1 Upload validation

For uploaded question images and any future documents:
- Enforce a strict allowlist of supported formats.
- Check file size, image dimensions/pixel count, and total upload frequency.
- Do not trust the original filename, extension, MIME header, or client-provided metadata.
- Inspect file signatures and attempt safe decoding with a maintained library.
- Reject malformed, oversized, unsupported, or decompression-bomb-like files.
- Re-encode supported images into a safe normalized format where appropriate; strip EXIF metadata, including GPS data.
- Generate random storage names. Never use user-provided filenames as paths.
- Store files outside the public web root or in private object storage.
- Serve private files through an authorization-checked controller or short-lived signed URLs.
- Use safe `Content-Disposition` and `X-Content-Type-Options: nosniff` headers.
- Set processing timeouts and memory limits.

### 10.2 Processing isolation

- Run OCR and image transformations asynchronously when practical.
- The current question-image flow uses the `ai-ocr` database queue, stores files on the private local disk, deletes each image after processing, and expires recognized text after 30 minutes. Abandoned tasks and remaining files are pruned every ten minutes; production must run a monitored queue worker before enabling image reading.
- Topic lessons, question solutions, and replies use the `ai-tutor` database queue. Prompt payloads are encrypted at rest, excluded from the queue job payload, deleted after processing, and pruned with credit release after six hours.
- Use a dedicated, least-privilege worker or external processing service where possible.
- Keep processing libraries updated.
- Never execute uploaded files.
- If antivirus scanning is available, scan before use, but do not treat a clean scan as proof that a file is safe.
- Keep original files only as long as needed and define deletion behavior for abandoned uploads.
- Prevent uploaded files from being interpreted as PHP or other executable content, especially on shared hosting.

### 10.3 cPanel storage rules

- Do not place uploads, backups, `.env`, logs, or database dumps in a publicly reachable directory.
- If public document root must be `public_html`, keep the Laravel application, `.env`, `storage`, and `vendor` outside it where the host permits.
- If the hosting layout cannot keep sensitive files outside the document root, correct the deployment layout before production rather than relying on obscure filenames.
- Ensure upload directories do not allow script execution.
- Test direct URL access to private uploads and verify that unauthorized requests are denied.

---

## 11. Database security and integrity

### 11.1 Database accounts

- Use a dedicated database account for the application.
- Grant only the database privileges the application needs; do not use a database superuser.
- Restrict remote database access where possible.
- Use unique credentials for production, staging, and local development.
- Rotate credentials after suspected exposure and when staff access changes.

### 11.2 Integrity controls

- Use foreign keys, unique constraints, check constraints where supported, and transactions for critical workflows.
- Add unique constraints for payment provider references, webhook event IDs, idempotency keys, and other one-time operations.
- Use transactions and locking for credits, payment transitions, subscriptions, and exam submission finalization.
- Avoid storing duplicated mutable values unless there is a defined reconciliation mechanism.
- Use UTC for stored timestamps and convert to local display time at the application boundary.
- Restrict direct production database editing. Prefer reviewed migrations and audited application workflows.

### 11.3 Sensitive data

- Minimize data collection and define a purpose and retention period for each sensitive field.
- Never store plaintext passwords, payment-card security codes, AI-provider secrets, or raw authentication tokens.
- Encrypt especially sensitive fields only where there is a clear key-management and queryability plan; encryption does not replace access control.
- Keep encryption keys separate from database backups where feasible.
- Do not put private student data into logs, analytics events, URLs, or exception traces.

### 11.4 Database export and import

- Restrict exports to authorized staff and log each export.
- Encrypt exports in transit and at rest; apply short retention and secure deletion.
- Do not use real student data in development or demo environments unless properly protected and authorized.
- Validate imported files and use staging tables or review workflows before publishing imported questions or answer keys.
- Record source, rights status, reviewer, and import batch for examination content.

---

## 12. Question bank, answer keys, and content integrity

- Separate draft, reviewed, verified, published, retired, and disputed states.
- Restrict answer-key creation and verification to authorized content roles.
- Record who created, edited, reviewed, approved, or withdrew a question and when.
- Preserve a revision history for question statements, options, answer keys, explanations, and source metadata.
- Require a review step before bulk imports or large-scale answer-key changes.
- Use checksums or version identifiers where useful for import integrity.
- Keep source/provenance and rights metadata with every content item.
- Restrict bulk exports and monitor high-volume browsing patterns.
- Use rate limits and abuse detection without blocking normal classroom usage unnecessarily.
- Provide a correction/dispute workflow and avoid presenting unverified content as official.
- Do not assume that publicly accessible past papers or answer schemes are automatically free to reproduce. Confirm permissions, licenses, and permitted uses before publishing.

---

## 13. PWA and offline security

- Cache only the resources and question packs required for the offline feature.
- Never cache passwords, session cookies, payment details, private admin pages, or sensitive API responses in the service worker cache.
- Use explicit cache allowlists and version cache names.
- Clear user-specific cached data on logout or account switch.
- Treat IndexedDB contents as user-controlled and potentially altered.
- Revalidate authorization, ownership, timestamps, and allowed operations when syncing offline activity.
- Do not accept client-submitted offline scores or credits as authoritative without server-side validation.
- Use unique client operation IDs to deduplicate retries and syncs.
- Resolve conflicts with a documented policy; do not silently overwrite newer server records.
- Explain that offline data stored on a shared device may be accessible to other device users.
- Do not store answer keys offline unless product rights and the feature's security model permit it.

---

## 14. Administration and staff security

- Require MFA for privileged accounts.
- Use separate staff accounts; never share administrator logins.
- Apply least-privilege permissions for content, finance, support, school administration, and system settings.
- Require re-authentication for sensitive changes such as role assignment, bulk export, refunds, pricing changes, and security configuration.
- Log actor, action, target, timestamp, outcome, and reason for privileged changes.
- Use approval workflows for high-risk operations when feasible.
- Alert on new super administrators, MFA removal, bulk exports, repeated failed logins, unusual refunds, and mass answer-key edits.
- Avoid production debug tools, unrestricted impersonation, and support backdoors.
- If impersonation is ever provided for support, require a reason, limit scope/time, visibly mark the session, log every action, and prevent access to secrets or payment credentials.

---

## 15. Secrets and environment configuration

### 15.1 Secret handling

Secrets include `APP_KEY`, database credentials, payment keys, AI provider keys, mail credentials, webhook secrets, and any signing/encryption keys.

- Keep secrets in server-side environment configuration or an approved secret manager.
- Never commit production `.env` files or secrets to Git.
- Never expose server secrets through Blade, JavaScript, source maps, public API responses, error pages, or client-side build variables.
- Use separate credentials for local, staging, and production.
- Give each provider key the narrowest available permissions.
- Rotate secrets after a suspected leak, staff departure with access, or provider incident.
- Keep a documented inventory of secret owner, purpose, environment, rotation process, and emergency revocation steps.
- Do not reuse `APP_KEY` across unrelated applications or environments.

### 15.2 Laravel production configuration

- Set `APP_ENV=production` and `APP_DEBUG=false`.
- Keep `APP_KEY` stable for the environment and protect it; changing it without a migration plan can invalidate encrypted data and sessions.
- Do not run `php artisan key:generate` against an established production application as a routine fix.
- Disable public access to debug tool routes and development dependencies.
- Review `config:cache`, `route:cache`, and `view:cache` during deployment; do not cache configuration containing unresolved or missing values.
- Keep Composer dependencies patched and review security advisories.
- Do not expose `.env`, `.git`, logs, SQL dumps, `composer.json` if unnecessary, or backup archives via the web server.
- Use HTTPS and secure mail/payment/API connections.

### 15.3 cPanel-specific hardening

- Confirm the web document root points to Laravel's `public` directory, not the project root.
- Keep application code, `.env`, `vendor`, and private storage outside `public_html` when the host supports it.
- Disable directory listing.
- Check file and directory permissions; avoid world-writable application files and never use `777` as a general fix.
- Ensure uploads cannot execute scripts.
- Use the host's supported PHP version and remove unsupported runtimes.
- Protect cron jobs and scheduled commands; do not expose secret-bearing command strings to unauthorized users.
- If SSH is available, use key-based access and disable password access where the host supports that control.
- Restrict cPanel accounts to the people who need them and enable MFA if offered.
- Confirm the host's backup, malware scanning, WAF, outbound network, TLS, and incident-support capabilities rather than assuming they exist.
- If the shared host cannot provide essential isolation, monitoring, or secure file placement, move the affected workload to a more suitable managed service.

---

## 16. Logging, monitoring, and alerting

### 16.1 Events to record

Record security-relevant events such as:
- Login success/failure and account recovery attempts.
- MFA enrollment, removal, and recovery.
- Permission/role changes and staff membership changes.
- Access-denied events for sensitive objects.
- Payment verification outcomes and webhook deduplication.
- Entitlement changes, refunds, and credit ledger entries.
- AI request ID, model/provider, usage/cost metadata, outcome, and safety flags.
- Upload validation failures and unusual upload volume.
- Bulk imports, exports, question verification changes, and data deletion.
- Secret/configuration changes where observable.

### 16.2 What not to log

Do not log:
- Passwords, OTP values, reset tokens, session cookies, bearer tokens, API keys, private keys, or webhook secrets.
- Full payment-card details.
- Full AI prompts or student-uploaded images by default.
- Unnecessary personal data, private messages, or complete database rows.
- Sensitive URL query parameters.

Use stable internal IDs and correlation/request IDs instead of copying sensitive content into logs.

### 16.3 Monitoring and alerts

Alert on:
- Repeated authentication failures and suspicious login patterns.
- Privileged account changes or MFA removal.
- Sudden AI usage/cost increases, failed provider calls, or credit reconciliation discrepancies.
- Invalid payment signatures, amount mismatches, repeated webhook failures, and payment/entitlement inconsistencies.
- Unusual data export, scraping, or file upload volume.
- High error rates, queue backlog, failed scheduled jobs, and backup failures.
- Unexpected changes to production files or dependencies, if file-integrity monitoring is available.

Keep logs access-controlled and define retention based on operational needs and applicable law. Monitoring must not become unnecessary surveillance of students.

---

## 17. Backups, recovery, and business continuity

- Automate database backups and back up required private files, uploads, and configuration separately.
- Store at least one backup outside the same hosting account or failure domain.
- Encrypt backups where supported and restrict who can download or restore them.
- Do not expose backup archives through the web root.
- Define recovery point objective (RPO) and recovery time objective (RTO) before launch.
- Test restoration on a separate environment on a documented schedule; a successful backup job does not prove a backup is restorable.
- Verify restored database/file consistency and confirm that secrets and access permissions are correct.
- Document how to rotate compromised credentials and restore service after compromise.
- Keep a known-good deployment artifact and database migration history.
- Ensure recovery procedures do not restore known-compromised code or re-enable revoked credentials.

**Initial operational target:** choose realistic RPO/RTO based on hosting plan and business needs; document the actual achievable figures instead of promising continuous availability on shared hosting.

---

## 18. Incident response

### 18.1 Response phases

1. **Prepare:** maintain contact details, provider escalation paths, backups, logs, and runbooks.
2. **Detect and triage:** validate the alert, assess affected systems/data, and preserve relevant evidence.
3. **Contain:** revoke exposed tokens/keys, disable affected endpoints or AI providers, suspend compromised accounts, and stop unsafe background jobs.
4. **Eradicate:** remove the root cause, patch the vulnerability, rotate secrets, and verify deployment integrity.
5. **Recover:** restore trusted service, reconcile payments/credits, validate data, and monitor closely.
6. **Communicate:** notify affected users, providers, school customers, regulators, or other parties when required by applicable law and contract.
7. **Learn:** document the timeline, impact, root cause, actions, and prevention tasks.

### 18.2 Specific playbooks

**Suspected account takeover**
- Revoke sessions and tokens; require password reset and MFA review.
- Review recent role, email, payment, export, and credit changes.
- Notify the account owner using a trusted contact channel.
- Preserve relevant audit logs without exposing private information.

**Payment or credit fraud**
- Disable the affected purchase/credit path if needed.
- Preserve provider references and internal ledger events.
- Verify transaction status with the provider.
- Reconcile duplicate events and reverse unauthorized entitlements using audited compensating entries.
- Do not delete financial evidence to make balances appear correct.

**AI provider key exposure or cost spike**
- Revoke/rotate the key with the provider.
- Disable or limit AI requests using a kill switch.
- Inspect logs for misuse without copying secrets into the investigation.
- Reconcile provider usage and strengthen budget/rate controls before re-enabling.

**Student data exposure**
- Restrict the exposed endpoint/storage and preserve evidence.
- Determine data categories, affected users, time window, and likely access.
- Obtain legal/privacy guidance on notification obligations.
- Notify affected parties and authorities when required.
- Correct access control and add regression tests before restoring the feature.

**Compromised cPanel or production host**
- Contact the hosting provider and preserve relevant evidence.
- Disable suspicious access, rotate credentials from a trusted device, and revoke sessions/tokens.
- Deploy from a trusted source rather than attempting to clean unknown files in place.
- Restore clean data where necessary and verify integrity.
- Evaluate whether the host remains suitable for production.

---

## 19. Privacy, minors, and Nigerian compliance

ExamPilot is intended for students and may be used by minors. Privacy and child-safety controls must be considered in product design and reviewed against the laws and regulations applicable at launch, including Nigeria's data-protection framework.

- Collect only information needed to provide the service.
- Provide clear privacy notices in accessible language, including what is collected, why, who receives it, retention periods, and how users can exercise their rights.
- Identify the appropriate lawful basis for each processing purpose and obtain parental/guardian consent where legally required.
- Do not assume that a student's consent alone is sufficient for every processing purpose.
- Avoid collecting precise location, contact lists, biometric data, or unnecessary identity documents.
- Do not expose student profiles or study activity publicly by default.
- Restrict school administrators and teachers to records necessary for their role.
- Define deletion, correction, access, and retention workflows.
- Assess international transfers and third-party AI/payment providers before sending personal data.
- Execute appropriate data-processing agreements with providers where needed.
- Define breach-assessment and notification procedures with qualified legal/privacy advice.
- Do not claim legal compliance solely because technical controls are implemented; obtain professional review for launch.

This section is a design checklist, not legal advice. Confirm current legal requirements and any applicable regulator guidance before launch.

---

## 20. Dependency, code, and deployment security

### 20.1 Secure development

- Use supported Laravel, PHP, database, and frontend dependency versions.
- Review dependency advisories and update security patches promptly.
- Commit `composer.lock` and the applicable frontend lockfile.
- Use code review for authentication, authorization, payment, AI-credit, file-upload, and admin changes.
- Keep development/staging isolated from production credentials and data.
- Run static analysis, tests, dependency checks, and formatting/linting in CI where available.
- Remove test routes, sample credentials, debug packages, and unused endpoints before release.
- Keep migrations backward-compatible when practical and prepare rollback/recovery steps for risky releases.

### 20.2 Deployment checklist

- [ ] Production environment and debug settings are correct.
- [ ] HTTPS works across the site and all authenticated routes.
- [ ] Web root points to the public directory only.
- [ ] `.env`, `.git`, logs, backups, and private storage are not web-accessible.
- [ ] Database user has limited privileges.
- [ ] Secrets are unique to production and absent from source control.
- [x] Admin MFA is enabled; verify first enrollment, sign-in, recovery, and high-risk step-up on staging.
- [ ] Rate limits are configured and tested.
- [ ] Payment webhooks are authenticated and idempotent.
- [ ] AI budget caps and emergency kill switch are tested.
- [ ] Uploads are private, validated, and non-executable.
- [ ] Scheduled tasks and queue workers are secured and monitored.
- [ ] Backups are completed and a restore has been tested.
- [ ] Error pages do not reveal stack traces or secrets.
- [ ] Security headers and CSP have been tested.
- [ ] Cross-user and cross-school authorization tests pass.
- [ ] Incident contacts and runbooks are available.

---

## 21. Security testing plan

### 21.1 Automated tests

Add tests for:
- Guest versus authenticated access to every private route.
- Student A cannot access Student B's records by changing IDs.
- School A cannot access School B's data.
- Mass assignment cannot modify role, credits, payment status, verification, or ownership fields.
- CSRF protections remain enabled for browser mutations.
- XSS payloads render as text or are safely sanitized.
- Search/sort filters cannot inject SQL.
- Login, OTP, reset, AI, upload, and payment endpoints enforce limits.
- Duplicate payment webhooks grant entitlements only once.
- Invalid signatures and amount/currency mismatches grant nothing.
- Concurrent AI requests cannot overspend credits.
- Retries/timeouts do not double-charge or double-refund.
- AI output that violates the schema is rejected safely.
- AI-generated HTML/script is not executed.
- Prompt-injection test cases cannot invoke unauthorized tools or reveal secrets.
- Uploads with spoofed MIME types, oversized dimensions, malformed files, and path traversal names are rejected.
- Offline sync cannot forge authoritative scores, credits, or ownership.
- Private files cannot be downloaded without authorization.
- Logout and account recovery revoke relevant sessions/tokens.

### 21.2 Manual security review

Before launch, review:
- Admin permissions and recovery.
- Payment lifecycle, refunds, and reconciliation.
- AI prompts, provider data terms, tool access, and cost limits.
- Upload pipeline and private storage.
- School tenant isolation.
- Export/import paths and question-bank protection.
- Hosting configuration and file permissions.
- Backup restoration and incident response.

### 21.3 External testing

Arrange an independent penetration test before significant scale or handling of substantial school contracts, and repeat after major architectural changes. Scope testing in writing and test only systems for which the project owner has authorization.

---

## 22. Minimum launch gates

ExamPilot should not launch paid public access until these gates are satisfied:

### Gate A — Identity and authorization
- Secure password hashing and account recovery.
- Privileged MFA.
- Policies for all private resources.
- Cross-user and cross-school isolation tests.

### Gate B — Financial integrity
- Provider-side payment verification.
- Idempotent webhook handling.
- Server-side entitlements.
- Atomic, auditable AI-credit ledger and reconciliation.

### Gate C — Content and AI
- Source/rights status on published content.
- Strict AI output validation and safe rendering.
- Prompt-injection defenses and no unauthorized tools.
- Per-user/global AI budgets and kill switch.

### Gate D — Hosting and data protection
- HTTPS, production debug disabled, secrets protected.
- Private uploads and non-executable upload storage.
- Backups stored separately and restore tested.
- No publicly accessible environment files, logs, or dumps.

### Gate E — Operations
- Security logging and alerts.
- Incident response contacts and runbooks.
- Dependency patching process.
- Privacy notice, retention policy, and compliance review.

If a gate is incomplete, disable the affected high-risk feature until the control is implemented.

---

## 23. Recommended Laravel implementation structure

Adapt to the actual project structure, but keep security responsibilities explicit.

```text
app/
  Http/
    Controllers/
    Middleware/
    Requests/
  Policies/
  Rules/
  Services/
    Payments/
    Entitlements/
    Credits/
    AI/
    Uploads/
    Audit/
  Jobs/
  Events/
  Listeners/
  Models/
database/
  migrations/
  factories/
  seeders/
tests/
  Feature/
    Authorization/
    Payments/
    Credits/
    AI/
    Uploads/
    Schools/
  Unit/
```

Recommended practices:
- Form Request classes for validation and authorization.
- Policies for resource-level access.
- Dedicated services for payment verification and credit-ledger transitions.
- Queue jobs for expensive AI/OCR work, with bounded retries and idempotency.
- Database transactions for all multi-record financial or entitlement changes.
- A centralized, privacy-conscious audit service for security-sensitive events.
- Feature tests that exercise real HTTP authorization behavior.

Do not put all security logic in controllers, Blade templates, or prompts.

---

## 24. Implementation sequence

### Phase 1 — Secure foundation
1. Configure production environment and HTTPS.
2. Implement authentication, verification, recovery, and privileged MFA.
3. Add policies, role permissions, tenant isolation, and Form Requests.
4. Add secure session settings, headers, logging, and rate limits.
5. Establish backup and restore procedures.

### Phase 2 — Financial and content integrity
1. Implement payment verification and webhook idempotency.
2. Implement entitlements and immutable credit ledger.
3. Add concurrency tests and reconciliation jobs.
4. Implement question provenance, review workflow, and audit trail.
5. Protect imports, exports, and answer keys.

### Phase 3 — AI and uploads
1. Implement private uploads, validation, safe processing, and deletion.
2. Add AI request budgets, credit reservation, output schema validation, and kill switch.
3. Add prompt-injection tests and tool restrictions.
4. Review provider privacy/retention settings and data minimization.
5. Add monitoring for cost spikes, failures, and abuse.

### Phase 4 — Production readiness
1. Complete security regression suite.
2. Run a deployment configuration review.
3. Test backup restoration and incident playbooks.
4. Conduct an independent security review proportional to launch risk.
5. Resolve critical/high findings before opening paid access.

---

## 25. Decisions to finalize before implementation

- Which payment provider(s) will be used, and which server-side verification flow is supported?
- Which AI provider(s) will process text and images, and what are their retention/training terms?
- Will students authenticate with email, phone, or both?
- What MFA method will privileged staff use?
- Which exact user roles and school permissions are required for the first release?
- What are the data-retention periods for AI conversations, images, audit logs, and inactive accounts?
- What RPO/RTO can the chosen host realistically provide?
- Does the cPanel host allow the Laravel project and private storage to remain outside the public document root?
- What are the initial per-user and global AI spend limits?
- Which content sources and licenses permit storage, display, offline use, and AI processing?

Record decisions in the project documentation and revisit them whenever the data handled, provider, deployment, or business model changes.

---

## 26. Security definition of done

A security-sensitive feature is complete only when:
- Its authorization rules are documented and enforced server-side.
- Inputs and provider responses are validated.
- Sensitive state changes are transactional and idempotent where required.
- Secrets and personal data are not exposed to clients or logs.
- Rate limits and abuse controls are present.
- Relevant audit events are emitted.
- Positive and negative tests cover expected and hostile behavior.
- Failure states deny access safely and provide a useful non-sensitive message.
- Operational monitoring, recovery, and ownership are defined.

**Final recommendation:** build ExamPilot as a secure Laravel modular monolith first, with strict server-side authorization, strong payment and credit integrity, private file handling, and a bounded AI layer. Shared hosting can support an initial release only if its configuration meets the security gates above; move queues, private storage, monitoring, or the whole application to managed infrastructure when the host cannot reliably meet them.
