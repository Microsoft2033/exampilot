# ExamPilot Database Design

**Document:** `database.md`  
**Product:** ExamPilot — Nigerian examination preparation and AI tutoring platform  
**Status:** Proposed logical schema for implementation  
**Primary stack:** Laravel, MySQL, Blade/Tailwind/Alpine.js, versioned JSON API  
**Database engine:** MySQL 8.0+ recommended; verify the actual hosting provider's version before deployment.

---

## 1. Purpose and scope

This document defines the proposed relational database for ExamPilot, a platform for WAEC, NECO, JAMB, NABTEB, and other Nigerian examinations. It supports:

- A searchable, rights-aware past-question bank, with coverage goals reaching back to 1995 where content is available and lawfully usable.
- Multiple-choice and theory questions, answer options, verified answer keys, explanations, topic tags, and source records.
- Practice sessions, timed mock examinations, responses, scoring, and progress analytics.
- An AI tutor that explains questions, assists with theory responses, and answers user-submitted questions subject to safety, usage, and cost controls.
- Free and paid plans, exam packages, subscriptions, AI credits, payments, and auditable financial records.
- Schools, teachers, classes, assignments, and student membership.
- Progressive Web App (PWA) offline practice and synchronization.
- Administrative content review, audit trails, and security controls.

This is a logical design, not a claim that every table must be migrated on day one. Implement it in phases, keep migrations small, and review the schema against the actual requirements before production.

## 2. Database conventions

### 2.1 Naming and primary keys

- Use `snake_case` for tables and columns.
- Use unsigned `BIGINT` auto-increment IDs for most internal primary keys. UUID/ULID identifiers may be added for public-facing or sync-facing records where enumeration is a concern.
- Use explicit foreign keys and indexes.
- Use `created_at` and `updated_at` for mutable records. Add `deleted_at` only when soft deletion is genuinely needed.
- Use UTC for persisted timestamps; convert to the user's locale for display.
- Use `DECIMAL`, never floating-point types, for money.
- Use integer counts for credits and question counts.
- Store uploaded files in private object/file storage; database rows should store storage keys and metadata, not file bytes.
- Do not store raw payment card data, payment gateway secrets, AI provider keys, or plaintext passwords.

### 2.2 Laravel types

Recommended mappings:
- `id`: `$table->id()`
- Foreign key: `$table->foreignId('...')->constrained()`
- Money: `$table->decimal('amount', 12, 2)`
- Percentage/rate: `$table->decimal('rate', 7, 4)`
- Status: string with validation and application-level constants; use database `CHECK` constraints only if the target MySQL version enforces them as expected.
- JSON: `$table->json('metadata')->nullable()` for genuinely flexible, non-core attributes. Avoid placing relational data in JSON.
- Long answer content: `LONGTEXT` if the expected length warrants it; otherwise `TEXT`/`MEDIUMTEXT`.

### 2.3 Integrity principles

1. Every question must have a source/provenance record or an explicit documented reason why it does not.
2. Rights and permitted use must be recorded before publishing copied exam content. Do not assume old exam papers or official marking schemes are automatically free to reproduce.
3. Keep answer correctness separate from answer publication status. An answer can be unreviewed, verified, disputed, or retired.
4. Never overwrite financial ledger history. Corrections should be compensating entries.
5. Payment status and entitlement status are server-controlled, not set by browser redirects.
6. Exam submissions and credit spending must be transactional and idempotent.
7. Do not cascade-delete financial, submitted-attempt, audit, or provenance history.
8. Cache and search indexes are derived data; MySQL remains the source of truth for core records.
9. Keep personal data collection minimal, particularly because many learners may be minors.
10. Use policy checks in Laravel for every school, teacher, student, question-management, and billing action.

---

## 3. Relationship overview

High-level relationships:

- `users` can have many `user_roles`, `school_memberships`, `practice_sessions`, `exam_attempts`, `ai_conversations`, `payments`, and `subscriptions`.
- `exam_bodies` have many `exams`; exams have many `exam_subjects`; subjects can belong to many exams through `exam_subjects`.
- `questions` belong to an exam subject and can be associated with topics through `question_topics`.
- Questions have versions, options, answer keys, explanations, source records, review records, and media assets.
- `practice_sessions` and `exam_attempts` belong to a user; each has response records referencing questions.
- AI conversations have messages and AI requests; usage is charged through a credit ledger.
- Products/pricing plans define entitlements; orders and payments record purchases; subscriptions grant time-bound access.
- Schools have memberships, classes, assignments, and assignment attempts.
- Offline packs and sync batches belong to a user and device registration.
- Administrative actions are captured in `audit_logs`.

---

## 4. Identity, access, and school membership

### 4.1 `users`

Core account record.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | Internal identifier |
| `public_id` | CHAR(26) or UUID | Unique public identifier; optional if ULID strategy is adopted |
| `name` | VARCHAR(160) | Display name |
| `email` | VARCHAR(254) nullable | Nullable if phone-first accounts are supported |
| `email_verified_at` | TIMESTAMP nullable | Verification time |
| `phone` | VARCHAR(32) nullable | Normalize to a consistent format |
| `phone_verified_at` | TIMESTAMP nullable | Verification time |
| `password` | VARCHAR(255) | Laravel password hash only |
| `status` | VARCHAR(24) | `active`, `pending`, `suspended`, `closed` |
| `preferred_locale` | VARCHAR(12) | Default `en` |
| `timezone` | VARCHAR(64) | Default `Africa/Lagos` for display preference |
| `last_login_at` | TIMESTAMP nullable | Security/analytics |
| `remember_token` | VARCHAR(100) nullable | Laravel-compatible |
| `created_at`, `updated_at` | TIMESTAMP | Required |

Constraints/indexes:
- Unique `email` when non-null; confirm the chosen MySQL collation and normalization rules.
- Unique `phone` when non-null if phone is used as an account identifier.
- Unique `public_id`.
- Index `(status, created_at)`.

Do not add a plaintext password column. If the product needs account recovery, use verified reset flows rather than revealing existing passwords.

### 4.2 `roles`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `name` | VARCHAR(80) unique | Examples: `student`, `teacher`, `school_admin`, `content_reviewer`, `support`, `admin` |
| `label` | VARCHAR(120) | Display label |
| `created_at`, `updated_at` | TIMESTAMP | |

### 4.3 `user_roles`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `user_id` | FK → `users.id` | |
| `role_id` | FK → `roles.id` | |
| `assigned_by` | FK → `users.id`, nullable | Admin/automation that granted role |
| `created_at` | TIMESTAMP | |

Constraints:
- Unique `(user_id, role_id)`.
- Index `(role_id, user_id)`.

For school-scoped roles, do not rely on a global role alone. Check the member's role and membership in the relevant school.

### 4.4 `user_profiles`

Optional profile fields separated from authentication.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `user_id` | FK → `users.id`, unique | One profile per user |
| `avatar_key` | VARCHAR(512) nullable | Storage key, not a public arbitrary URL |
| `date_of_birth` | DATE nullable | Collect only if required; restrict access |
| `education_level` | VARCHAR(40) nullable | |
| `state_code` | VARCHAR(80) nullable | Optional; avoid collecting precise location unnecessarily |
| `onboarding_completed_at` | TIMESTAMP nullable | |
| `preferences` | JSON nullable | Non-sensitive UI preferences only |
| `created_at`, `updated_at` | TIMESTAMP | |

### 4.5 `schools`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `name` | VARCHAR(200) | |
| `slug` | VARCHAR(220) unique | |
| `school_code` | VARCHAR(80) nullable | Optional invitation/registration code |
| `email` | VARCHAR(254) nullable | |
| `phone` | VARCHAR(32) nullable | |
| `state` | VARCHAR(80) nullable | |
| `status` | VARCHAR(24) | `pending`, `active`, `suspended`, `closed` |
| `created_by` | FK → `users.id`, nullable | |
| `created_at`, `updated_at` | TIMESTAMP | |

### 4.6 `school_memberships`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `school_id` | FK → `schools.id` | |
| `user_id` | FK → `users.id` | |
| `school_role` | VARCHAR(32) | `owner`, `admin`, `teacher`, `student` |
| `status` | VARCHAR(24) | `invited`, `active`, `suspended`, `left` |
| `joined_at` | TIMESTAMP nullable | |
| `created_at`, `updated_at` | TIMESTAMP | |

Constraints:
- Unique `(school_id, user_id)`.
- Index `(user_id, status)` and `(school_id, school_role, status)`.

### 4.7 `school_classes`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `school_id` | FK → `schools.id` | |
| `name` | VARCHAR(120) | Example: SS2 Science |
| `academic_year` | VARCHAR(20) | Example: `2026/2027` |
| `status` | VARCHAR(24) | `active`, `archived` |
| `created_at`, `updated_at` | TIMESTAMP | |

Unique `(school_id, name, academic_year)`.

### 4.8 `school_class_members`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `school_class_id` | FK → `school_classes.id` | |
| `school_membership_id` | FK → `school_memberships.id` | |
| `created_at` | TIMESTAMP | |

Unique `(school_class_id, school_membership_id)`.

Validate in application code that the membership belongs to the same school as the class.

---

## 5. Examination catalogue

### 5.1 `exam_bodies`

Examples: WAEC, NECO, JAMB, NABTEB. These are catalogue labels, not endorsements or claims of affiliation.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `name` | VARCHAR(120) | |
| `code` | VARCHAR(40) unique | Stable identifier, e.g. `WAEC` |
| `description` | TEXT nullable | |
| `website_url` | VARCHAR(512) nullable | Official website if maintained |
| `status` | VARCHAR(24) | `active`, `inactive` |
| `created_at`, `updated_at` | TIMESTAMP | |

### 5.2 `exams`

Represents an examination/programme, such as WASSCE, SSCE, UTME, or a NABTEB exam.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `exam_body_id` | FK → `exam_bodies.id` | |
| `name` | VARCHAR(160) | |
| `code` | VARCHAR(60) | |
| `level` | VARCHAR(40) nullable | Secondary, tertiary-entry, etc. |
| `description` | TEXT nullable | |
| `status` | VARCHAR(24) | `active`, `inactive` |
| `created_at`, `updated_at` | TIMESTAMP | |

Unique `(exam_body_id, code)`; index `(status, name)`.

### 5.3 `subjects`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `name` | VARCHAR(140) | |
| `code` | VARCHAR(50) nullable | |
| `slug` | VARCHAR(170) unique | |
| `description` | TEXT nullable | |
| `status` | VARCHAR(24) | `active`, `inactive` |
| `created_at`, `updated_at` | TIMESTAMP | |

If subject codes are not globally unique, do not impose a global unique constraint on `code`.

### 5.4 `exam_subjects`

Connects exams and subjects and stores exam-specific settings.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `exam_id` | FK → `exams.id` | |
| `subject_id` | FK → `subjects.id` | |
| `paper_structure` | JSON nullable | Versioned metadata only |
| `default_duration_minutes` | SMALLINT nullable | |
| `status` | VARCHAR(24) | `active`, `inactive` |
| `created_at`, `updated_at` | TIMESTAMP | |

Unique `(exam_id, subject_id)`.

### 5.5 `exam_years`

A catalogue of available exam years, rather than creating a table per year.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `year` | SMALLINT unique | For example, 1995 |
| `label` | VARCHAR(80) nullable | Optional label such as session |
| `created_at`, `updated_at` | TIMESTAMP | |

Only add years that are useful to the product; the target range does not imply every year's papers are available or licensed.

### 5.6 `topics`

Supports nested subject topics.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `subject_id` | FK → `subjects.id` | |
| `parent_id` | FK → `topics.id`, nullable | Parent topic |
| `name` | VARCHAR(180) | |
| `slug` | VARCHAR(200) | |
| `description` | TEXT nullable | |
| `sort_order` | INT unsigned | |
| `status` | VARCHAR(24) | `active`, `inactive` |
| `created_at`, `updated_at` | TIMESTAMP | |

Unique `(subject_id, slug)`; index `(subject_id, parent_id, sort_order)`. Enforce no self-parenting and prevent topic cycles in application logic.

---

## 6. Question bank, provenance, and review

### 6.1 `content_sources`

Records where question material originated and what rights apply.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `name` | VARCHAR(200) | Publisher, examination body, licensed provider, or internal source |
| `source_type` | VARCHAR(40) | `official`, `licensed`, `user_submitted`, `original`, `public_reference`, `other` |
| `source_url` | VARCHAR(1000) nullable | |
| `rights_status` | VARCHAR(40) | `pending_review`, `licensed`, `permission_granted`, `public_domain_confirmed`, `restricted`, `unknown` |
| `rights_holder` | VARCHAR(200) nullable | |
| `license_reference` | VARCHAR(255) nullable | Contract or permission reference; avoid public disclosure |
| `license_start_at` | TIMESTAMP nullable | |
| `license_end_at` | TIMESTAMP nullable | |
| `permitted_uses` | JSON nullable | For example, display, practice, explanation, offline access |
| `reviewed_by` | FK → `users.id`, nullable | |
| `reviewed_at` | TIMESTAMP nullable | |
| `notes` | TEXT nullable | Internal notes |
| `created_at`, `updated_at` | TIMESTAMP | |

A source can be used only if its current rights status and permitted use allow the proposed publication. Restrict access to contractual notes.

### 6.2 `questions`

Stable identity for a question. Content changes should be captured in `question_versions`.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `public_id` | CHAR(26) or UUID unique | Useful for public APIs and offline sync |
| `exam_subject_id` | FK → `exam_subjects.id` | |
| `exam_year_id` | FK → `exam_years.id`, nullable | Null for original practice questions |
| `paper_code` | VARCHAR(80) nullable | Paper/session identifier |
| `question_number` | VARCHAR(40) nullable | Text permits values such as `1(a)` |
| `question_type` | VARCHAR(30) | `single_choice`, `multiple_choice`, `theory`, `true_false`, `fill_blank`, `matching`, `other` |
| `difficulty` | VARCHAR(20) nullable | `easy`, `medium`, `hard` |
| `marks` | DECIMAL(7,2) nullable | Maximum marks |
| `status` | VARCHAR(24) | `draft`, `in_review`, `published`, `retired`, `blocked` |
| `current_version_id` | FK → `question_versions.id`, nullable | Added after `question_versions` exists; SQLite relies on application-managed integrity because its table-rebuild path cannot add this circular foreign key safely |
| `created_by` | FK → `users.id`, nullable | |
| `published_at` | TIMESTAMP nullable | |
| `created_at`, `updated_at` | TIMESTAMP | |

Recommended indexes:
- `(exam_subject_id, exam_year_id, status)`
- `(exam_year_id, paper_code, question_number)`
- `(status, question_type, difficulty)`

Do not rely on a unique constraint for `(exam_subject_id, exam_year_id, paper_code, question_number)` unless the import process can handle questions with missing/repeated numbers. Use a deterministic import fingerprint and deduplication review.

### 6.3 `question_versions`

Immutable content revisions. When question wording or options change, create a new version rather than silently changing a version already used in an exam attempt.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `question_id` | FK → `questions.id` | |
| `version_number` | INT unsigned | Increment per question |
| `stem` | LONGTEXT | Question text; sanitize rendered HTML/Markdown |
| `instructions` | TEXT nullable | |
| `answer_format` | VARCHAR(40) nullable | Theory rubric, numeric, choice, etc. |
| `language_code` | VARCHAR(12) | Default `en` |
| `source_id` | FK → `content_sources.id`, nullable | Provenance |
| `source_page` | VARCHAR(40) nullable | |
| `source_reference` | VARCHAR(255) nullable | |
| `content_fingerprint` | CHAR(64) nullable | SHA-256 for deduplication |
| `change_summary` | TEXT nullable | |
| `previous_question_status` | VARCHAR(24) nullable | Set on correction revisions to support reviewer rejection and safe restoration |
| `created_by` | FK → `users.id`, nullable | |
| `created_at` | TIMESTAMP | |

Unique `(question_id, version_number)`; index `(source_id, content_fingerprint)`.

For strict immutability, enforce version creation through a service and restrict update/delete permissions. Existing attempts should refer to the version they received.

### 6.4 `question_options`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `question_version_id` | FK → `question_versions.id` | |
| `option_key` | VARCHAR(12) | `A`, `B`, `C`, `D`, etc. |
| `option_text` | LONGTEXT | |
| `sort_order` | SMALLINT unsigned | |
| `media_asset_id` | FK → `media_assets.id`, nullable | Optional image/diagram |
| `created_at`, `updated_at` | TIMESTAMP | |

Unique `(question_version_id, option_key)` and `(question_version_id, sort_order)`.

Do not expose correctness flags in the public question endpoint before submission. Correctness belongs in protected answer-key records.

### 6.5 `question_answer_keys`

One or more answer-key entries for a question version.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `question_version_id` | FK → `question_versions.id` | |
| `answer_type` | VARCHAR(30) | `option`, `text`, `numeric`, `rubric`, `multiple` |
| `answer_payload` | JSON or LONGTEXT | Structured answer, normalized carefully |
| `accepted_answers` | JSON nullable | Alternative accepted answers where applicable |
| `marking_notes` | LONGTEXT nullable | Internal or learner-visible according to policy |
| `marks_available` | DECIMAL(7,2) nullable | |
| `verification_status` | VARCHAR(24) | `unverified`, `in_review`, `verified`, `disputed`, `retired` |
| `verified_by` | FK → `users.id`, nullable | |
| `verified_at` | TIMESTAMP nullable | |
| `source_id` | FK → `content_sources.id`, nullable | May differ from question source |
| `created_at`, `updated_at` | TIMESTAMP | |

Indexes: `(question_version_id, verification_status)` and `(source_id, verification_status)`.

Restrict answer keys to authorized reviewer/admin endpoints. AI-generated answers must not automatically be marked as verified official answers.

### 6.6 `question_explanations`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `question_version_id` | FK → `question_versions.id` | |
| `body` | LONGTEXT | Explanation text |
| `explanation_type` | VARCHAR(24) | `editorial`, `teacher`, `ai_generated`, `official` |
| `verification_status` | VARCHAR(24) | `unreviewed`, `in_review`, `verified`, `rejected` |
| `source_id` | FK → `content_sources.id`, nullable | |
| `created_by` | FK → `users.id`, nullable | |
| `reviewed_by` | FK → `users.id`, nullable | |
| `reviewed_at` | TIMESTAMP nullable | |
| `created_at`, `updated_at` | TIMESTAMP | |

Index `(question_version_id, verification_status)`.

### 6.7 `question_topics`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `question_id` | FK → `questions.id` | |
| `topic_id` | FK → `topics.id` | |
| `created_at` | TIMESTAMP | |

Unique `(question_id, topic_id)`. Ensure topic subject matches question subject in application code.

### 6.8 `media_assets`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `storage_disk` | VARCHAR(40) | Private/local/object storage disk |
| `storage_key` | VARCHAR(1000) | Storage object key |
| `original_filename` | VARCHAR(255) nullable | Treat as untrusted input |
| `mime_type` | VARCHAR(120) | Server-detected MIME type |
| `size_bytes` | BIGINT unsigned | |
| `sha256` | CHAR(64) nullable | Integrity/deduplication |
| `width` | INT unsigned nullable | Images only |
| `height` | INT unsigned nullable | Images only |
| `status` | VARCHAR(24) | `quarantined`, `approved`, `rejected`, `deleted` |
| `uploaded_by` | FK → `users.id`, nullable | |
| `created_at`, `updated_at` | TIMESTAMP | |

Validate size and actual file type, scan uploads where available, randomize storage names, and never execute uploaded files.

### 6.9 `question_reviews`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `question_id` | FK → `questions.id` | |
| `question_version_id` | FK → `question_versions.id`, nullable | |
| `reviewer_id` | FK → `users.id` | |
| `review_type` | VARCHAR(32) | `content`, `answer`, `rights`, `quality`, `report` |
| `decision` | VARCHAR(24) | `approved`, `rejected`, `changes_requested`, `escalated` |
| `comments` | TEXT nullable | |
| `reviewed_at` | TIMESTAMP | |
| `created_at` | TIMESTAMP | |

Index `(question_id, review_type, reviewed_at)`.

### 6.10 `question_reports`

Learners can report a suspected incorrect answer or content issue.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `question_id` | FK → `questions.id` | |
| `question_version_id` | FK → `question_versions.id`, nullable | |
| `reported_by` | FK → `users.id`, nullable | Allow privacy-preserving anonymous reports only if product policy permits |
| `report_type` | VARCHAR(32) | `wrong_answer`, `unclear`, `duplicate`, `rights`, `other` |
| `details` | TEXT nullable | |
| `status` | VARCHAR(24) | `open`, `triaged`, `resolved`, `dismissed` |
| `triaged_by` | FK → `users.id`, nullable | |
| `triaged_at` | TIMESTAMP nullable | |
| `resolved_by` | FK → `users.id`, nullable | |
| `resolved_at` | TIMESTAMP nullable | |
| `resolution_notes` | TEXT nullable | Staff decision and follow-up |
| `question_blocked_at` | TIMESTAMP nullable | When triage removed this question from practice |
| `question_restored_at` | TIMESTAMP nullable | When a reviewer restored the previously blocked version |
| `created_at`, `updated_at` | TIMESTAMP | |

Index `(status, created_at)` and `(question_id, status)`.

---

## 7. Practice, mock exams, responses, and results

### 7.1 `practice_sessions`

A flexible practice session: topic practice, revision, random questions, or exam-year practice.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `public_id` | CHAR(26) or UUID unique | |
| `user_id` | FK → `users.id` | |
| `exam_subject_id` | FK → `exam_subjects.id` | |
| `session_type` | VARCHAR(30) | `topic`, `year`, `random`, `custom`, `revision` |
| `filters` | JSON nullable | Store selected filters, not a replacement for response rows |
| `question_count` | INT unsigned | Planned count |
| `status` | VARCHAR(24) | `in_progress`, `submitted`, `abandoned`, `expired` |
| `started_at` | TIMESTAMP | |
| `submitted_at` | TIMESTAMP nullable | |
| `created_at`, `updated_at` | TIMESTAMP | |

Indexes: `(user_id, status, created_at)` and `(exam_subject_id, created_at)`.

### 7.2 `practice_session_questions`

Snapshot of the questions and versions assigned to a practice session.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `practice_session_id` | FK → `practice_sessions.id` | |
| `question_id` | FK → `questions.id` | |
| `question_version_id` | FK → `question_versions.id` | Exact version presented |
| `position` | INT unsigned | |
| `marks_available` | DECIMAL(7,2) nullable | Snapshot of scoring weight |
| `created_at` | TIMESTAMP | |

Unique `(practice_session_id, position)`; index `(practice_session_id, question_id)`.

### 7.3 `practice_responses`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `practice_session_question_id` | FK → `practice_session_questions.id` | |
| `response_payload` | JSON nullable | Choice IDs, text answer, or structured response |
| `is_correct` | BOOLEAN nullable | Null until evaluated; do not expose internal key |
| `marks_awarded` | DECIMAL(7,2) nullable | |
| `feedback` | LONGTEXT nullable | |
| `answered_at` | TIMESTAMP nullable | |
| `evaluated_at` | TIMESTAMP nullable | |
| `created_at`, `updated_at` | TIMESTAMP | |

Unique `practice_session_question_id` if each assigned question has one final response. If response history/autosave history is needed, use a separate `response_events` table.

### 7.4 `exam_attempts`

A formal timed mock exam attempt.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `public_id` | CHAR(26) or UUID unique | |
| `user_id` | FK → `users.id` | |
| `exam_subject_id` | FK → `exam_subjects.id` | |
| `exam_year_id` | FK → `exam_years.id`, nullable | |
| `mode` | VARCHAR(24) | `timed`, `practice`, `school_assignment` |
| `duration_seconds` | INT unsigned | Server-defined duration |
| `status` | VARCHAR(24) | `created`, `in_progress`, `submitted`, `auto_submitted`, `expired`, `voided` |
| `started_at` | TIMESTAMP nullable | |
| `deadline_at` | TIMESTAMP nullable | Server-calculated deadline |
| `submitted_at` | TIMESTAMP nullable | |
| `score` | DECIMAL(9,2) nullable | |
| `max_score` | DECIMAL(9,2) nullable | |
| `percentage` | DECIMAL(6,2) nullable | |
| `result_summary` | JSON nullable | Derived summary/cache only |
| `created_at`, `updated_at` | TIMESTAMP | |

Indexes: `(user_id, status, created_at)`; `(exam_subject_id, submitted_at)`.

### 7.5 `exam_attempt_questions`

Question/version snapshot for a timed attempt.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `exam_attempt_id` | FK → `exam_attempts.id` | |
| `question_id` | FK → `questions.id` | |
| `question_version_id` | FK → `question_versions.id` | |
| `position` | INT unsigned | |
| `marks_available` | DECIMAL(7,2) nullable | |
| `created_at` | TIMESTAMP | |

Unique `(exam_attempt_id, position)`; index `(exam_attempt_id, question_id)`.

### 7.6 `exam_attempt_responses`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `exam_attempt_question_id` | FK → `exam_attempt_questions.id` | |
| `response_payload` | JSON nullable | |
| `marks_awarded` | DECIMAL(7,2) nullable | |
| `is_correct` | BOOLEAN nullable | |
| `evaluation_status` | VARCHAR(24) | `pending`, `auto_graded`, `ai_assisted`, `human_reviewed`, `needs_review` |
| `feedback` | LONGTEXT nullable | |
| `answered_at` | TIMESTAMP nullable | |
| `evaluated_at` | TIMESTAMP nullable | |
| `created_at`, `updated_at` | TIMESTAMP | |

Unique `exam_attempt_question_id` for the current final answer. Keep event/history records separately if required.

### 7.7 `response_events` (optional, recommended for robust autosave)

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `response_type` | VARCHAR(24) | `practice`, `exam` |
| `response_id` | BIGINT | ID of the corresponding response row |
| `event_type` | VARCHAR(24) | `saved`, `changed`, `submitted` |
| `event_version` | INT unsigned | Monotonic client/server version |
| `payload_hash` | CHAR(64) nullable | |
| `created_at` | TIMESTAMP | |

Because `response_id` can refer to different tables, a conventional FK is not possible. If strong relational integrity is required, use separate practice/exam event tables or a unified response table. Do not accept a client-supplied score or trusted timestamp as authoritative.

### 7.8 Scoring rules

- Auto-grade objective questions against protected answer keys.
- Store the question version presented so later edits do not change historical results.
- Theory grading can be automated as feedback, but label AI scoring as provisional unless reviewed by an authorized human or explicitly described as practice feedback.
- Score calculation and final submission must occur server-side in a transaction.
- Prevent duplicate submissions with state checks and idempotency tokens.
- Store only necessary response data; define retention periods for essays and AI feedback.

---

## 8. AI tutor and usage accounting

### 8.1 `ai_conversations`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `public_id` | CHAR(26) or UUID unique | |
| `user_id` | FK → `users.id` | |
| `title` | VARCHAR(200) nullable | |
| `context_exam_subject_id` | FK → `exam_subjects.id`, nullable | |
| `status` | VARCHAR(24) | `active`, `archived`, `blocked` |
| `last_message_at` | TIMESTAMP nullable | |
| `created_at`, `updated_at` | TIMESTAMP | |

Index `(user_id, status, last_message_at)`.

### 8.2 `ai_messages`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `conversation_id` | FK → `ai_conversations.id` | |
| `role` | VARCHAR(20) | `user`, `assistant`, `system`, `tool` |
| `content` | LONGTEXT nullable | Store only what is needed; apply retention policy |
| `content_type` | VARCHAR(24) | `text`, `image_reference`, `structured`, `mixed` |
| `media_asset_id` | FK → `media_assets.id`, nullable | Uploaded image reference |
| `sequence_number` | INT unsigned | Ordered messages |
| `status` | VARCHAR(24) | `pending`, `complete`, `failed`, `moderated` |
| `created_at`, `updated_at` | TIMESTAMP | |

Unique `(conversation_id, sequence_number)`; index `(conversation_id, created_at)`.

Do not store hidden chain-of-thought. Store the user-facing answer, safe structured output, and minimal diagnostic metadata.

### 8.3 `ai_requests`

One row per billable or trackable AI operation.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `public_id` | CHAR(26) or UUID unique | |
| `user_id` | FK → `users.id` | |
| `conversation_id` | FK → `ai_conversations.id`, nullable | |
| `user_message_id` | FK → `ai_messages.id`, nullable | |
| `assistant_message_id` | FK → `ai_messages.id`, nullable | |
| `task_type` | VARCHAR(40) | `explain_mcq`, `solve_theory`, `image_question`, `grade_practice`, `generate_practice`, `general_tutor` |
| `provider` | VARCHAR(80) nullable | Provider name, not secret |
| `model` | VARCHAR(120) nullable | Model identifier |
| `status` | VARCHAR(24) | `queued`, `running`, `succeeded`, `failed`, `cancelled`, `moderated` |
| `input_tokens` | BIGINT unsigned nullable | Provider usage if available |
| `output_tokens` | BIGINT unsigned nullable | |
| `estimated_cost` | DECIMAL(12,6) nullable | Internal cost estimate |
| `actual_cost` | DECIMAL(12,6) nullable | Internal accounting |
| `credits_reserved` | INT unsigned | Default 0 |
| `credits_charged` | INT unsigned | Default 0 |
| `credits_refunded` | INT unsigned | Default 0 |
| `idempotency_key` | VARCHAR(100) | Prevent duplicate charge/request |
| `error_code` | VARCHAR(80) nullable | Sanitized code; do not expose secrets |
| `started_at` | TIMESTAMP nullable | |
| `completed_at` | TIMESTAMP nullable | |
| `created_at`, `updated_at` | TIMESTAMP | |

Unique `(user_id, idempotency_key)`; indexes `(user_id, created_at)`, `(status, created_at)`, `(provider, model, created_at)`.

Do not put raw prompts, provider API keys, or sensitive stack traces into broad-access logs. Restrict cost reports to authorized staff.

### 8.4 `ai_feedback`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `ai_request_id` | FK → `ai_requests.id` | |
| `user_id` | FK → `users.id` | |
| `rating` | TINYINT unsigned nullable | Validate allowed range, e.g. 1–5 |
| `feedback_type` | VARCHAR(32) nullable | `helpful`, `incorrect`, `unclear`, `unsafe`, `other` |
| `comments` | TEXT nullable | Optional |
| `created_at` | TIMESTAMP | |

Unique `(ai_request_id, user_id)`.

### 8.5 `credit_accounts`

A convenient balance projection, not the sole source of truth.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `user_id` | FK → `users.id`, unique | |
| `available_credits` | BIGINT | Non-negative under normal operation |
| `reserved_credits` | BIGINT | Credits held for running requests |
| `updated_at` | TIMESTAMP | |

All balance changes must be reconciled against `credit_ledger_entries`. Update balance and ledger in the same database transaction while locking the account row.

### 8.6 `credit_ledger_entries`

Append-only ledger for grants, reservations, charges, releases, and refunds.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `user_id` | FK → `users.id` | |
| `ai_request_id` | FK → `ai_requests.id`, nullable | |
| `entry_type` | VARCHAR(24) | `grant`, `reserve`, `charge`, `release`, `refund`, `adjustment`, `expiry` |
| `available_delta` | BIGINT | Signed change |
| `reserved_delta` | BIGINT | Signed change |
| `reference_type` | VARCHAR(60) nullable | Reference category |
| `reference_id` | VARCHAR(100) nullable | Reference identifier |
| `idempotency_key` | VARCHAR(120) unique | Unique ledger operation key |
| `description` | VARCHAR(255) nullable | |
| `created_by` | FK → `users.id`, nullable | Admin/system actor |
| `created_at` | TIMESTAMP | |

Indexes `(user_id, created_at)` and `(ai_request_id, entry_type)`.

Ledger entries are immutable. Use compensating entries for correction. Define and test whether unused credits expire, whether purchased credits differ from promotional credits, and the refund policy before launch.

### 8.7 `ai_safety_events` (recommended)

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `user_id` | FK → `users.id`, nullable | |
| `ai_request_id` | FK → `ai_requests.id`, nullable | |
| `event_type` | VARCHAR(40) | `rate_limited`, `input_blocked`, `output_blocked`, `abuse_flag`, `provider_error` |
| `severity` | VARCHAR(16) | `info`, `low`, `medium`, `high` |
| `rule_code` | VARCHAR(80) nullable | |
| `metadata` | JSON nullable | No secrets or unnecessary raw sensitive content |
| `created_at` | TIMESTAMP | |

Index `(event_type, created_at)` and `(user_id, created_at)`.

---

## 9. Products, plans, subscriptions, payments, and entitlements

### 9.1 `products`

A sellable item or access bundle.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `code` | VARCHAR(80) unique | Stable product code |
| `name` | VARCHAR(180) | |
| `description` | TEXT nullable | |
| `product_type` | VARCHAR(30) | `subscription`, `exam_package`, `credit_pack`, `school_plan`, `one_time_access` |
| `status` | VARCHAR(24) | `draft`, `active`, `retired` |
| `metadata` | JSON nullable | Display/configuration metadata only |
| `created_at`, `updated_at` | TIMESTAMP | |

### 9.2 `prices`

Versioned prices so price changes do not rewrite historic purchases.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `product_id` | FK → `products.id` | |
| `currency` | CHAR(3) | Usually `NGN` |
| `amount` | DECIMAL(12,2) | |
| `billing_interval` | VARCHAR(20) nullable | `day`, `week`, `month`, `year`, or null for one-time |
| `interval_count` | SMALLINT unsigned nullable | |
| `is_active` | BOOLEAN | |
| `effective_from` | TIMESTAMP | |
| `effective_until` | TIMESTAMP nullable | |
| `created_at`, `updated_at` | TIMESTAMP | |

Index `(product_id, currency, is_active)`.

### 9.3 `product_entitlements`

Defines access granted by a product.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `product_id` | FK → `products.id` | |
| `entitlement_key` | VARCHAR(100) | Example: `ai.monthly_credits`, `questions.subject_access`, `offline.download` |
| `value` | JSON nullable | Quota/limit/configuration |
| `created_at`, `updated_at` | TIMESTAMP | |

Unique `(product_id, entitlement_key)`.

### 9.4 `orders`

Represents a purchase attempt.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `public_id` | CHAR(26) or UUID unique | |
| `user_id` | FK → `users.id` | |
| `status` | VARCHAR(24) | `pending`, `paid`, `failed`, `cancelled`, `refunded`, `partially_refunded` |
| `currency` | CHAR(3) | |
| `subtotal` | DECIMAL(12,2) | |
| `discount_total` | DECIMAL(12,2) | Default 0 |
| `tax_total` | DECIMAL(12,2) | Default 0 where applicable |
| `total` | DECIMAL(12,2) | |
| `idempotency_key` | VARCHAR(100) | |
| `paid_at` | TIMESTAMP nullable | |
| `created_at`, `updated_at` | TIMESTAMP | |

Unique `(user_id, idempotency_key)`; index `(user_id, status, created_at)`.

### 9.5 `order_items`

Snapshot of the product/price purchased.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `order_id` | FK → `orders.id` | |
| `product_id` | FK → `products.id` | |
| `price_id` | FK → `prices.id` | |
| `product_name_snapshot` | VARCHAR(180) | |
| `quantity` | SMALLINT unsigned | Normally 1 for digital access |
| `unit_amount` | DECIMAL(12,2) | Snapshot |
| `line_total` | DECIMAL(12,2) | Snapshot |
| `created_at`, `updated_at` | TIMESTAMP | |

Index `(order_id)`.

### 9.6 `payments`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `order_id` | FK → `orders.id` | |
| `user_id` | FK → `users.id` | |
| `gateway` | VARCHAR(40) | Provider identifier |
| `gateway_reference` | VARCHAR(180) nullable | |
| `idempotency_key` | VARCHAR(100) | |
| `amount` | DECIMAL(12,2) | |
| `currency` | CHAR(3) | |
| `status` | VARCHAR(24) | `initiated`, `pending`, `successful`, `failed`, `reversed`, `refunded` |
| `gateway_status` | VARCHAR(100) nullable | Sanitized provider status |
| `verified_at` | TIMESTAMP nullable | Server-side verification |
| `paid_at` | TIMESTAMP nullable | |
| `failure_code` | VARCHAR(80) nullable | |
| `metadata` | JSON nullable | No card secrets or authentication secrets |
| `created_at`, `updated_at` | TIMESTAMP | |

Unique `(gateway, gateway_reference)` where the gateway reference is non-null; enforce idempotency by `(gateway, idempotency_key)` or a globally unique key as appropriate. Index `(order_id, status)` and `(user_id, created_at)`.

Verify amount, currency, order, and provider status on the server. Never grant access solely because the browser returned to a success page.

### 9.7 `payment_webhook_events`

Webhook inbox for reliable, idempotent processing.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `gateway` | VARCHAR(40) | |
| `event_id` | VARCHAR(180) | Provider event ID |
| `event_type` | VARCHAR(120) | |
| `signature_valid` | BOOLEAN | |
| `processing_status` | VARCHAR(24) | `received`, `processing`, `processed`, `failed`, `ignored` |
| `payload_hash` | CHAR(64) | Hash for audit/deduplication |
| `received_at` | TIMESTAMP | |
| `processed_at` | TIMESTAMP nullable | |
| `failure_code` | VARCHAR(80) nullable | |
| `created_at`, `updated_at` | TIMESTAMP | |

Unique `(gateway, event_id)`. Store raw webhook payloads only if necessary, encrypted/restricted and with a defined retention period. Validate signatures before applying business changes.

### 9.8 `subscriptions`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `user_id` | FK → `users.id` | |
| `product_id` | FK → `products.id` | |
| `order_item_id` | FK → `order_items.id`, nullable | |
| `status` | VARCHAR(24) | `pending`, `active`, `past_due`, `cancelled`, `expired` |
| `starts_at` | TIMESTAMP nullable | |
| `ends_at` | TIMESTAMP nullable | |
| `cancelled_at` | TIMESTAMP nullable | |
| `auto_renew` | BOOLEAN | Only if supported |
| `created_at`, `updated_at` | TIMESTAMP | |

Indexes `(user_id, status, ends_at)` and `(status, ends_at)`.

### 9.9 `user_entitlements`

Materialized access grants, including one-time purchases, subscriptions, school grants, or promotions.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `user_id` | FK → `users.id` | |
| `entitlement_key` | VARCHAR(100) | |
| `value` | JSON nullable | Limits or configuration |
| `source_type` | VARCHAR(40) | `subscription`, `order`, `school`, `promotion`, `admin` |
| `source_id` | VARCHAR(100) nullable | Reference to source record |
| `starts_at` | TIMESTAMP nullable | |
| `ends_at` | TIMESTAMP nullable | |
| `status` | VARCHAR(24) | `active`, `revoked`, `expired` |
| `created_by` | FK → `users.id`, nullable | |
| `created_at`, `updated_at` | TIMESTAMP | |

Indexes `(user_id, entitlement_key, status)` and `(ends_at, status)`. Since `source_id` can reference multiple tables, verify source integrity in application code or model grants in separate tables if stronger FK integrity is needed.

### 9.10 `promotions` and `promotion_redemptions` (optional)

`promotions`: `id`, unique `code`, `discount_type`, `discount_value`, `starts_at`, `ends_at`, `max_redemptions`, `per_user_limit`, `status`, timestamps.

`promotion_redemptions`: `id`, `promotion_id` FK, `user_id` FK, `order_id` FK, `discount_amount` DECIMAL, `redeemed_at`. Add indexes and unique constraints that match the redemption policy.

---

## 10. School assignments

### 10.1 `assignments`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `school_id` | FK → `schools.id` | |
| `school_class_id` | FK → `school_classes.id`, nullable | |
| `created_by_membership_id` | FK → `school_memberships.id` | Teacher/admin |
| `title` | VARCHAR(200) | |
| `instructions` | TEXT nullable | |
| `exam_subject_id` | FK → `exam_subjects.id` | |
| `settings` | JSON nullable | Time limit, attempts, feedback rules |
| `opens_at` | TIMESTAMP nullable | |
| `due_at` | TIMESTAMP nullable | |
| `status` | VARCHAR(24) | `draft`, `published`, `closed`, `archived` |
| `created_at`, `updated_at` | TIMESTAMP | |

Indexes `(school_id, status, due_at)` and `(school_class_id, status)`.

### 10.2 `assignment_questions`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `assignment_id` | FK → `assignments.id` | |
| `question_id` | FK → `questions.id` | |
| `question_version_id` | FK → `question_versions.id` | Exact version |
| `position` | INT unsigned | |
| `marks_available` | DECIMAL(7,2) nullable | |
| `created_at` | TIMESTAMP | |

Unique `(assignment_id, position)`.

### 10.3 `assignment_attempts`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `assignment_id` | FK → `assignments.id` | |
| `user_id` | FK → `users.id` | |
| `exam_attempt_id` | FK → `exam_attempts.id`, nullable | Reuse formal attempt engine if suitable |
| `status` | VARCHAR(24) | `not_started`, `in_progress`, `submitted`, `graded`, `late`, `excused` |
| `started_at` | TIMESTAMP nullable | |
| `submitted_at` | TIMESTAMP nullable | |
| `score` | DECIMAL(9,2) nullable | |
| `feedback` | TEXT nullable | |
| `created_at`, `updated_at` | TIMESTAMP | |

Unique `(assignment_id, user_id)` if only one attempt is allowed. If multiple attempts are allowed, use `(assignment_id, user_id, attempt_number)` instead.

---

## 11. Offline PWA downloads and synchronization

### 11.1 `user_devices`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `user_id` | FK → `users.id` | |
| `device_public_id` | VARCHAR(100) | Random app-generated device identifier |
| `device_name` | VARCHAR(120) nullable | User-provided/display label |
| `platform` | VARCHAR(40) nullable | |
| `last_seen_at` | TIMESTAMP nullable | |
| `revoked_at` | TIMESTAMP nullable | |
| `created_at`, `updated_at` | TIMESTAMP | |

Unique `(user_id, device_public_id)`.

Do not use a device identifier as authentication by itself.

### 11.2 `offline_packs`

A named, versioned bundle of questions eligible for offline use.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `public_id` | CHAR(26) or UUID unique | |
| `name` | VARCHAR(180) | |
| `exam_subject_id` | FK → `exam_subjects.id` | |
| `version` | INT unsigned | |
| `content_manifest` | JSON | IDs, versions, hashes and resource references |
| `size_bytes` | BIGINT unsigned nullable | |
| `rights_validated_at` | TIMESTAMP nullable | Ensure offline rights permit it |
| `status` | VARCHAR(24) | `draft`, `published`, `retired` |
| `published_at` | TIMESTAMP nullable | |
| `created_at`, `updated_at` | TIMESTAMP | |

Unique `(exam_subject_id, version)`; index `(status, published_at)`.

### 11.3 `offline_pack_downloads`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `offline_pack_id` | FK → `offline_packs.id` | |
| `user_id` | FK → `users.id` | |
| `user_device_id` | FK → `user_devices.id` | |
| `download_status` | VARCHAR(24) | `requested`, `ready`, `downloaded`, `revoked`, `expired` |
| `downloaded_at` | TIMESTAMP nullable | |
| `expires_at` | TIMESTAMP nullable | |
| `created_at`, `updated_at` | TIMESTAMP | |

Unique `(offline_pack_id, user_device_id)` if only one active grant per device/pack. Verify the user/device relationship in application logic.

### 11.4 `sync_batches`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `user_id` | FK → `users.id` | |
| `user_device_id` | FK → `user_devices.id` | |
| `client_batch_id` | VARCHAR(100) | Client-generated idempotency identifier |
| `status` | VARCHAR(24) | `received`, `processing`, `processed`, `partial`, `failed` |
| `received_count` | INT unsigned | |
| `accepted_count` | INT unsigned | |
| `rejected_count` | INT unsigned | |
| `result_summary` | JSON nullable | |
| `received_at` | TIMESTAMP | |
| `processed_at` | TIMESTAMP nullable | |
| `created_at`, `updated_at` | TIMESTAMP | |

Unique `(user_id, user_device_id, client_batch_id)`.

### 11.5 `sync_items`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `sync_batch_id` | FK → `sync_batches.id` | |
| `client_item_id` | VARCHAR(100) | |
| `item_type` | VARCHAR(40) | `practice_response`, `exam_response`, `progress_event` |
| `payload_hash` | CHAR(64) nullable | |
| `status` | VARCHAR(24) | `accepted`, `rejected`, `duplicate`, `needs_review` |
| `server_record_type` | VARCHAR(60) nullable | |
| `server_record_id` | VARCHAR(100) nullable | |
| `error_code` | VARCHAR(80) nullable | |
| `created_at`, `updated_at` | TIMESTAMP | |

Unique `(sync_batch_id, client_item_id)`.

Offline data is untrusted input. Validate ownership, question versions, allowed time windows, entitlements, payload shape, and duplicate submission keys on the server.

---

## 12. Progress and analytics

### 12.1 `user_question_progress`

A current-state projection for fast progress screens. Rebuildable from completed attempts/responses where possible.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `user_id` | FK → `users.id` | |
| `question_id` | FK → `questions.id` | |
| `attempt_count` | INT unsigned | |
| `correct_count` | INT unsigned | |
| `last_answered_at` | TIMESTAMP nullable | |
| `last_is_correct` | BOOLEAN nullable | |
| `mastery_score` | DECIMAL(6,2) nullable | Clearly define calculation |
| `updated_at` | TIMESTAMP | |

Unique `(user_id, question_id)`; index `(user_id, updated_at)`.

### 12.2 `user_topic_progress`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `user_id` | FK → `users.id` | |
| `topic_id` | FK → `topics.id` | |
| `questions_attempted` | INT unsigned | |
| `questions_correct` | INT unsigned | |
| `last_practiced_at` | TIMESTAMP nullable | |
| `mastery_score` | DECIMAL(6,2) nullable | |
| `updated_at` | TIMESTAMP | |

Unique `(user_id, topic_id)`.

### 12.3 `user_activity_events` (optional)

Use a carefully limited event schema for product analytics rather than logging every keystroke or sensitive answer.

Columns: `id`, nullable `user_id` FK, `event_name`, `occurred_at`, nullable `session_id`, nullable `properties` JSON, timestamps. Index `(event_name, occurred_at)` and `(user_id, occurred_at)`. Define retention and access controls.

---

## 13. Administration, audit, and operational tables

### 13.1 `audit_logs`

Append-only record of security-sensitive and administrative actions.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `actor_user_id` | FK → `users.id`, nullable | Null for system actor |
| `action` | VARCHAR(120) | e.g. `question.publish`, `payment.verify`, `user.suspend` |
| `target_type` | VARCHAR(100) nullable | |
| `target_id` | VARCHAR(100) nullable | Polymorphic identifier |
| `ip_hash` | CHAR(64) nullable | Prefer minimized/pseudonymized IP where feasible |
| `user_agent_summary` | VARCHAR(255) nullable | Avoid unnecessary fingerprinting |
| `request_id` | VARCHAR(100) nullable | Correlate with application logs |
| `before_summary` | JSON nullable | Redacted summary, not full secrets |
| `after_summary` | JSON nullable | Redacted summary |
| `created_at` | TIMESTAMP | |

Indexes `(actor_user_id, created_at)`, `(action, created_at)`, `(target_type, target_id)`. Do not store passwords, tokens, full payment details, or full private AI conversations in audit records.

### 13.2 `admin_notes` (optional)

Columns: `id`, `author_user_id` FK, `target_type`, `target_id`, `note` TEXT, `visibility`, timestamps. Restrict to authorized roles and avoid putting secrets or unnecessary personal data in notes.

### 13.3 `idempotency_records` (optional shared utility)

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `user_id` | FK → `users.id`, nullable | |
| `scope` | VARCHAR(100) | Endpoint/operation scope |
| `idempotency_key` | VARCHAR(120) | |
| `request_hash` | CHAR(64) | Detect key reuse with a different payload |
| `status` | VARCHAR(24) | `processing`, `completed`, `failed` |
| `response_code` | SMALLINT unsigned nullable | |
| `response_body` | JSON nullable | Store only safe replay response data |
| `expires_at` | TIMESTAMP nullable | |
| `created_at`, `updated_at` | TIMESTAMP | |

Unique `(scope, idempotency_key)` or `(user_id, scope, idempotency_key)` depending on whether the key is globally scoped.

---

## 14. Recommended indexes and query patterns

Create indexes only after considering actual query plans and data volume. These are likely high-value indexes:

- Questions: `(exam_subject_id, exam_year_id, status)`, `(status, question_type, difficulty)`.
- Question versions: `(question_id, version_number)` unique and `(source_id, content_fingerprint)`.
- Topics: `(subject_id, parent_id, sort_order)`.
- Attempts: `(user_id, status, created_at)`, `(exam_subject_id, submitted_at)`.
- AI requests: `(user_id, created_at)`, `(status, created_at)`.
- Credit ledger: `(user_id, created_at)`.
- Orders/payments: `(user_id, status, created_at)`, `(order_id, status)`.
- Subscriptions: `(user_id, status, ends_at)`.
- School assignments: `(school_id, status, due_at)`.
- Sync batches: unique idempotency key plus `(status, received_at)`.
- Audit logs: `(actor_user_id, created_at)`, `(action, created_at)`.

Use `EXPLAIN` on slow catalogue and history queries. Avoid adding an index to every column: indexes increase storage and write cost.

For full-text search, MySQL FULLTEXT can be a first-stage solution for question text. If search needs typo tolerance, advanced relevance, synonyms, or large-scale indexing, introduce a dedicated search engine later. Keep its index rebuildable from MySQL.

---

## 15. Foreign-key and deletion policy

Recommended default:
- `RESTRICT` or `NO ACTION` for question/provenance history, payments, orders, ledgers, submitted attempts, and audit logs.
- `CASCADE` only for true dependent child rows that have no independent retention need, such as a draft form's disposable child data, and only after review.
- `SET NULL` for optional actor references when an account may be anonymized or removed, provided audit/retention requirements allow it.

Avoid soft-deleting a parent while application code assumes related rows still exist. For account closure, use a defined process: revoke sessions and devices, cancel/revoke entitlements as appropriate, anonymize eligible personal fields, and preserve legally required transactional records. Confirm legal and accounting retention obligations before setting retention durations.

---

## 16. Data rights, accuracy, and content workflow

Suggested workflow:

1. Create a `content_sources` record and review rights/provenance.
2. Import a question as `draft`, recording its source and stable identifiers.
3. Create a `question_versions` row and related options/media.
4. Enter an answer key and explanation with an explicit verification status.
5. Run automated validation: required options, correct option count, marks, year, subject, duplicate fingerprint, and malformed content.
6. Have a qualified reviewer approve question wording, answer correctness, and source rights as applicable.
7. Publish only if all publication gates pass.
8. When content changes, create a new version; do not rewrite historical attempt content.
9. Allow learners to report errors; track resolution in `question_reports` and `question_reviews`.
10. Periodically review expired licenses and unverified content; unpublish or disable offline packs if rights expire.

Do not label a generated answer “official” unless it is supported by an authorized source. Clearly distinguish official/authorized marking schemes, editorial explanations, teacher explanations, and AI-generated guidance.

---

## 17. Transactional flows

### 17.1 Submit a timed examination

Within a transaction:
1. Lock the attempt row (`SELECT ... FOR UPDATE`).
2. Confirm the attempt belongs to the authenticated user and is `in_progress`.
3. Check the server deadline and submission policy.
4. Validate and persist final responses.
5. Grade objective questions using protected answer keys.
6. Mark theory answers as awaiting evaluation where applicable.
7. Calculate objective score and maximum score consistently.
8. Set the attempt to `submitted` or `auto_submitted`.
9. Commit and return the stored result.

A duplicate request should return the existing submission/result instead of grading or charging twice.

### 17.2 Reserve and charge AI credits

Within a transaction:
1. Insert or locate the request using an idempotency key.
2. Lock the user's `credit_accounts` row.
3. Confirm sufficient available credits and current entitlement/rate limits.
4. Move credits from available to reserved and write a ledger entry.
5. Commit before making a potentially slow external AI call.
6. On success, atomically charge actual credits and release any unused reservation.
7. On failure/cancellation, release the reservation according to policy.
8. Reconcile ledger and account balances with scheduled checks.

Never hold a database transaction open while waiting for an AI provider.

### 17.3 Confirm a payment

1. Receive a provider webhook or initiate server-side verification.
2. Verify signature/authenticity and event ID.
3. Persist an idempotent webhook inbox record.
4. Confirm provider status, amount, currency, order reference, and user/order match.
5. In a transaction, lock the order, mark payment/order appropriately, and grant entitlements exactly once.
6. Commit; queue receipt/notification work after commit.
7. Record failure or reversal as a new state/ledger event, not by erasing history.

### 17.4 Import question content

Use a queued import job with a batch record if large imports are expected. Validate rows, record source and rights, calculate fingerprints, report duplicates, and stage content for review. Failed rows should be retriable without duplicating successful rows.

---

## 18. Migration sequence

Build migrations in small, reviewable batches. Recommended sequence:

### Phase A — Foundation
1. `users` and authentication support
2. `roles`, `user_roles`, `user_profiles`
3. `schools`, `school_memberships`, `school_classes`, `school_class_members` (school features may be delayed)

### Phase B — Catalogue and question bank
4. `exam_bodies`, `exams`, `subjects`, `exam_subjects`, `exam_years`, `topics`
5. `content_sources`, `media_assets`
6. `questions`, `question_versions`
7. `question_options`, `question_answer_keys`, `question_explanations`
8. `question_topics`, `question_reviews`, `question_reports`

Circular reference note: `questions.current_version_id` references `question_versions`, while `question_versions.question_id` references `questions`. Create `questions` with a nullable pointer, create `question_versions`, then add the foreign-key constraint in a subsequent migration on engines that support it. SQLite keeps the pointer indexed without a database FK because its Laravel table-rebuild path can drop unrelated question columns; the content service must always set a valid version ID.

### Phase C — Learning
9. `practice_sessions`, `practice_session_questions`, `practice_responses`
10. `exam_attempts`, `exam_attempt_questions`, `exam_attempt_responses`
11. Optional `response_events`
12. `user_question_progress`, `user_topic_progress`

### Phase D — AI and credits
13. `ai_conversations`, `ai_messages`
14. `ai_requests`, `ai_feedback`, `ai_safety_events`
15. `credit_accounts`, `credit_ledger_entries`

### Phase E — Monetization
16. `products`, `prices`, `product_entitlements`
17. `orders`, `order_items`, `payments`, `payment_webhook_events`
18. `subscriptions`, `user_entitlements`
19. Optional promotion tables

### Phase F — Schools and offline
20. `assignments`, `assignment_questions`, `assignment_attempts`
21. `user_devices`, `offline_packs`, `offline_pack_downloads`
22. `sync_batches`, `sync_items`

### Phase G — Operations
23. `audit_logs`, optional `admin_notes`, `idempotency_records`
24. Add/adjust indexes based on measured query plans
25. Add retention/cleanup jobs and consistency checks

The exact sequence may change to accommodate Laravel migration dependencies. Do not create every table in one enormous migration.

---

## 19. Laravel implementation guidance

- Use Eloquent models for core entities, explicit relationship methods, and Form Request validation.
- Use Policies/Gates for authorization; hide admin routes in the UI as well, but never rely on UI hiding as access control.
- Use service classes for exam submission, credit ledger operations, payment confirmation, question publishing, and offline synchronization.
- Use database transactions and `lockForUpdate()` for balances, final submission, entitlement grants, and other race-sensitive operations.
- Dispatch external notifications, AI jobs, and analytics after transaction commit.
- Keep payment and AI provider integration behind interfaces so providers can be changed without rewriting business logic.
- Use Laravel queues where available. If shared hosting lacks a persistent queue worker, start with a scheduler/cron-driven queue or synchronous fallback for non-critical tasks, while keeping long-running AI calls off user-facing request paths wherever possible.
- Protect administrative changes with audit events and explicit reviewer permissions.
- Use factories and seeders for catalogue scaffolding and development fixtures. Do not seed copied past questions or marking schemes unless the content is lawfully available for that use.
- Write migrations that support rollback where feasible; for destructive schema changes, use staged expand-and-contract deployments.
- Keep `.env` values and provider credentials out of source control.

### Suggested model families

`User`, `Role`, `School`, `SchoolMembership`, `ExamBody`, `Exam`, `Subject`, `ExamSubject`, `ExamYear`, `Topic`, `ContentSource`, `Question`, `QuestionVersion`, `QuestionOption`, `QuestionAnswerKey`, `QuestionExplanation`, `PracticeSession`, `PracticeResponse`, `ExamAttempt`, `ExamAttemptResponse`, `AiConversation`, `AiMessage`, `AiRequest`, `CreditAccount`, `CreditLedgerEntry`, `Product`, `Price`, `Order`, `OrderItem`, `Payment`, `Subscription`, `UserEntitlement`, `Assignment`, `OfflinePack`, `SyncBatch`, `AuditLog`.

Create separate models for pivot tables only where they need their own behavior or metadata.

---

## 20. Testing and acceptance criteria

Before calling the schema implementation ready, verify:

### Schema integrity
- All expected foreign keys and indexes exist.
- Duplicate role grants, duplicate options, duplicate session positions, duplicate order keys, duplicate payment events, and duplicate sync batches are rejected.
- Nullable unique values behave as expected under the chosen MySQL collation.
- Deleting or closing a user cannot accidentally cascade-delete payment, attempt, audit, or content-provenance history.
- Question versions can be created and historical attempts remain tied to the version originally presented.

### Learning
- A learner can start, save, resume, and submit practice.
- Timed exam deadlines are calculated on the server.
- Duplicate submission requests do not create duplicate scores or submissions.
- Answer keys are never exposed before permitted.
- AI-graded theory answers are labelled correctly and can be reviewed.

### Monetization
- Prices are snapshotted on order items.
- Payment callbacks cannot grant entitlements without server-side verification.
- Replayed webhooks and repeated checkout submissions are idempotent.
- AI credit reservations, charges, refunds, and releases reconcile with the ledger.
- A failed AI request follows the documented credit-refund policy.

### Content rights and quality
- Questions without approved provenance cannot be published.
- Expired/restricted sources can trigger unpublishing or prevent new distribution.
- Import deduplication catches likely duplicates without silently merging distinct questions.
- Unverified and AI-generated answers are clearly distinguished from verified answers.

### Privacy and security
- Users cannot read another user's attempts, AI history, or downloads.
- School teachers cannot access classes outside their authorized school.
- Uploaded media is validated and private where appropriate.
- Audit records contain no credentials or payment secrets.
- Retention/anonymization behavior is tested.

### Operations
- Backup and restore procedures are documented and tested.
- Slow catalogue queries are examined with `EXPLAIN`.
- A scheduled consistency job detects credit-balance mismatches.
- Migrations run against the minimum supported MySQL version in CI/staging.

---

## 21. Decisions to confirm before production

The following are product/business decisions rather than reasons to block the initial schema:

1. **Account identity:** email-only, phone-only, or either; whether learners can use shared school devices.
2. **Pricing:** subscription periods, one-time exam packages, AI credit bundles, free quotas, and school pricing.
3. **Credit policy:** whether credits expire, refund rules, promotional credit behavior, and reservation limits.
4. **Question rights:** which years/exam bodies/content providers have documented permission, and what offline use is allowed.
5. **Theory marking:** automated feedback only, teacher review, or a hybrid workflow.
6. **Offline policy:** which content may be downloaded, for how long, and whether downloaded content requires periodic revalidation.
7. **School tenancy:** whether school features are part of launch or a later phase.
8. **Retention:** retention windows for AI conversations, uploaded images, attempts, audit logs, and payment records.
9. **Search:** MySQL FULLTEXT initially or an external search service from launch.
10. **Hosting:** exact MySQL version, queue availability, cron frequency, storage limits, and backup/restore options.

---

## 22. Final recommendation

Treat this as the target relational design, then implement the **foundation + catalogue/question bank + practice** path first. Add AI credits and billing before opening paid AI usage; add school and offline features when their workflows are ready. Prioritize source rights, answer verification, immutable attempt versions, transactional credit accounting, and idempotent payment processing from the beginning. These controls are much more expensive to retrofit after the platform has real users and revenue.
