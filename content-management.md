# ExamPilot Content Management System

**Project:** ExamPilot  
**Document type:** Content operations, editorial workflow, and content-governance specification  
**Content scope:** Past questions, options, answer keys, explanations, theory questions, marking guidance, diagrams/images, topic notes, mock exams, and AI-generated practice content  
**Status:** Implementation blueprint  
**Core principle:** No item should be presented as official, verified, downloadable, or AI-processable unless its source, review state, and applicable rights permit that use.

**External content provider:** ALOC is the selected examination-content API. Handle its questions and enrichments as provider-controlled content, not as ExamPilot-owned permanent bank records. Its currently published standard terms permit operational caching for up to 48 hours, prohibit bulk/cold mirroring, require active paid access for commercial delivery, and restrict third-party AI training/evaluation uses. Check current contract and endpoint terms before enabling each display, cache, offline, export, or AI workflow. See [ALOC developer terms](https://www.aloc.com.ng/terms) and [ALOC API guide](https://www.aloc.com.ng/docs/getting-started).

---

## 1. Purpose

ExamPilot's content bank is a central product asset. The platform needs a repeatable way to acquire, import, classify, verify, publish, correct, license, and retire content without confusing official historical examination material with original or AI-generated practice.

This document defines:
- Content types and metadata.
- Provenance, licensing, and usage rights.
- Editorial roles and approval workflow.
- Manual and bulk ingestion.
- Question and answer quality assurance.
- Versioning, correction, disputes, and takedowns.
- AI-generated content handling.
- Search, release, coverage reporting, and operational metrics.
- Security and implementation requirements.

## 2. Content-management goals

1. Make accurate content easy to discover by exam, year, subject, and topic.
2. Preserve provenance and permission records.
3. Keep drafts and unverified answers out of public verified collections.
4. Make every change traceable to an authorized actor or import batch.
5. Support both manual authoring and controlled bulk import.
6. Distinguish official past questions, licensed content, original practice, and AI-generated material.
7. Allow corrections without losing historical context.
8. Prevent unauthorized downloads, exports, or AI processing of restricted content.
9. Measure coverage honestly rather than claiming complete year ranges without evidence.

---

## 3. Content types

### 3.1 Primary types

- **Official past question:** historical examination content from an identified source, published only where reproduction/display rights permit.
- **Licensed question:** content covered by a documented license or permission.
- **Original practice question:** written by ExamPilot or a contributor under an agreed rights arrangement.
- **AI-generated practice question:** produced by an AI workflow; clearly labelled and subject to review requirements.
- **Theory question:** open-ended question with an answer, solution outline, rubric, or marking guidance where available and authorized.
- **Explanation/learning note:** educational explanation connected to a question or topic.
- **Mock-exam item:** a question assembled into a practice exam under a defined exam configuration.
- **Diagram or image asset:** a visual attached to a question or explanation with its own source and usage rights where needed.

### 3.2 Keep content classes distinct

Do not label an AI-generated question as a past question. Do not describe an AI-generated marking guide as an official marking scheme. Do not treat a contributor's statement that content is “from the internet” as proof of permission.

The UI should make the content type and verification state visible wherever a student could reasonably mistake one for another.

---

## 4. Content data model

Reconcile this logical model with `database.md` before creating migrations. Avoid duplicate fields if an existing schema already expresses the same concept.

### 4.1 Examination catalogue

**Exam body**
- Name and abbreviation, such as WAEC, NECO, JAMB/UTME, NABTEB.
- Official website/source reference where appropriate.
- Active status and notes.

**Examination**
- Exam body, display name, exam type, description, and status.
- Applicable date/period rules where relevant.

**Exam year/session**
- Examination relationship, year/session label, and availability status.
- Coverage note if the archive is incomplete.

**Subject**
- Name, code if applicable, aliases, and status.

**Topic**
- Subject relationship, parent topic if hierarchical, display order, and aliases.

### 4.2 Question

Recommended logical fields:
- Stable ID and public-safe identifier.
- Content type/source category.
- Exam body/exam/year/session/subject references where applicable.
- Topic links, including multiple topics when appropriate.
- Question type: single-choice MCQ, multiple-select, short answer, theory, or another explicitly supported type.
- Question statement, instructions, and language.
- Options and display order for objective questions.
- Correct answer or answer key stored separately from student-facing question data.
- Explanation/solution and its own review state.
- Difficulty estimate and syllabus/topic mapping, if supported.
- Marks/weighting and negative-marking configuration only when relevant and verified.
- Asset references for images, diagrams, tables, or audio if a future use case needs them.
- Content version, status, created/updated actor, and timestamps.
- Provenance/rights record and verification state.
- Import batch or authoring session reference.

### 4.3 Answer and marking guidance

Separate:
- Official answer/marking scheme, if authorized and genuinely sourced.
- Verified editorial answer.
- Contributor-proposed answer.
- AI-generated answer or explanation.
- Student-facing feedback.

For theory questions, store rubric/mark allocation and expected points when authorized. Preserve the identity of the source and reviewer. Do not silently convert an AI-generated response into an “official answer.”

### 4.4 Source and rights records

Use a separate source/rights record or a well-defined linked model rather than one free-text URL field.

Recommended attributes:
- Source name/organization.
- Source URL or internal acquisition reference.
- Rights holder/contact if known.
- License/permission type and evidence reference.
- Allowed uses: internal storage, display, commercial display, download, offline pack, derivative adaptation, AI processing, redistribution, and attribution.
- Allowed territory, audience, and duration where applicable.
- Permission start/end date and renewal status.
- Attribution wording.
- Restrictions or special conditions.
- Review status and responsible reviewer.
- Takedown/contact details.
- Last verified date and next review date.

A source URL alone does not establish permission. If rights are uncertain, mark the content `rights_pending` and keep it out of public or AI processing paths until reviewed.

### 4.5 Revision history

Keep a version or revision record for meaningful changes to:
- Question statement and instructions.
- Options and answer key.
- Explanation and marking guidance.
- Topic/syllabus mapping.
- Source, rights, and verification state.
- Assets and their provenance.

Record editor, timestamp, change reason, prior version/reference, and review decision. For published material, prefer creating a new revision and republishing it after review rather than silently overwriting the live item.

---

## 5. Status model

Use separate but related states for publication, verification, and rights. One status field should not try to express all three.

### 5.1 Publication state

- `draft`
- `in_review`
- `approved`
- `published`
- `retired`
- `rejected`

### 5.2 Verification state

- `unverified`
- `editorially_verified`
- `source_verified`
- `disputed`
- `correction_required`

Define each label in the admin UI. “Source verified” should mean that the item was checked against an identified, appropriate source—not merely that a URL exists.

### 5.3 Rights state

- `rights_pending`
- `permitted`
- `restricted`
- `expired`
- `withdrawn`
- `not_applicable` only for content whose rights analysis has determined this is appropriate

Publication must be blocked unless the rights state and allowed-use flags permit the requested operation. Verification does not imply copyright permission, and permission does not imply answer accuracy.

### 5.4 AI processing eligibility

Maintain an explicit eligibility decision or derive it from reviewed rights/policy attributes. Do not assume that content permitted for display is automatically permitted to be sent to an external AI provider, embedded, or used to generate derivatives.

---

## 6. Roles and permissions

Suggested roles; the actual implementation should use explicit permissions and Laravel policies.

| Role | Typical capabilities | Restrictions |
|---|---|---|
| Content author | Create/edit own drafts; attach proposed sources | Cannot publish or mark own content verified without review |
| Content importer | Upload files and review import validation reports | Cannot bypass rights checks or approve all imported content |
| Subject reviewer | Review questions and proposed answers for assigned subjects | Cannot change global roles or payment settings |
| Rights reviewer | Verify licenses/permissions and allowed uses | Cannot declare answer accuracy solely from rights evidence |
| Publisher/editor | Publish approved, rights-cleared revisions | Cannot bypass required review states |
| Administrator | Manage content settings and workflows | Sensitive actions remain audited; least privilege applies |
| Auditor/read-only reviewer | Inspect revisions, sources, decisions, and reports | No content mutation unless separately granted |

Use separation of duties for high-risk bulk imports and publication. At minimum, content authoring and verification should not be treated as the same approval step for official or high-impact content.

---

## 7. End-to-end content workflow

### Stage 1 — Acquisition

1. Identify the source and the intended collection.
2. Record how the content was obtained.
3. Check applicable permission/license and permitted uses.
4. Create a source record and, where relevant, an acquisition batch.
5. Keep uncertain content private and marked `rights_pending`.
6. Do not scrape or redistribute a source merely because it is publicly reachable.

### Stage 2 — Ingestion

1. Validate the input format and file size.
2. Assign an import batch ID and uploader.
3. Scan/inspect files and safely parse supported formats.
4. Normalize text and structure without silently changing the question's meaning.
5. Store raw input securely when retention is justified and permitted.
6. Report invalid, duplicate, incomplete, and ambiguous records.
7. Create drafts rather than publishing imported content automatically.

### Stage 3 — Classification

Assign:
- Exam body and exam type.
- Year/session where known.
- Subject and topic tags.
- Question type.
- Source category.
- Language and any necessary accessibility description.
- Asset references.
- Difficulty only when a defined rubric or calibrated process exists.

If the year, subject, or source cannot be confirmed, mark it unknown/pending instead of guessing.

### Stage 4 — Answer and explanation review

Reviewers check:
- Whether the question statement is complete and faithful to the source.
- Whether options are in the right order and no option is missing.
- Whether the answer key is supported.
- Whether explanations are correct, clear, and age-appropriate.
- Whether images, formulas, tables, symbols, and units survived import accurately.
- Whether the item duplicates another question.
- Whether theory rubrics and mark allocations are authentic and authorized.
- Whether AI-generated material is labelled and reviewed at the required level.

### Stage 5 — Rights review

Confirm that the proposed publication and product features are permitted:
- Public display.
- Commercial access.
- Print/export/download.
- Offline storage.
- AI processing and retrieval.
- Adaptation, excerpting, and derivative practice generation.
- Attribution and territory/term restrictions.

If any required use is not permitted, disable that use or exclude the content.

### Stage 6 — Approval and publication

Before publication:
- Required fields are present.
- The content is approved by the appropriate reviewer.
- Rights state permits the intended use.
- Answer and explanation verification labels are accurate.
- Assets are safe and authorized.
- Search/filter metadata is valid.
- The published revision and actor are recorded.

Publish a specific revision. If content changes later, the new revision must pass the required checks.

### Stage 7 — Monitoring and correction

- Collect user reports with question/version identifiers.
- Triage reports by severity.
- Temporarily hide or flag potentially harmful or materially incorrect answers when appropriate.
- Assign a reviewer and record the decision.
- Publish a corrected revision or retire the item.
- Notify affected users where the correction materially changes a recent result and the product can identify them appropriately.

---

## 8. Bulk import specification

### 8.1 Supported formats

Start with a controlled CSV/XLSX import template and a reviewed JSON format if needed. PDF/OCR ingestion can be added as a separate pipeline; it should not be treated as equivalent to clean structured imports.

The import template should define:
- Required and optional columns.
- Allowed values and examples.
- How options and correct answers are represented.
- How source/rights references are attached.
- How years and subjects are mapped.
- How images/assets are referenced.
- How to represent missing or uncertain values.
- Character encoding and newline rules.

### 8.2 Import process

1. Authorize uploader and validate upload.
2. Create import batch and preserve the original file only as policy permits.
3. Parse into staging records.
4. Validate schema, references, lengths, option counts, answer formats, and rights metadata.
5. Detect likely duplicates using exact normalized text and similarity checks as review signals.
6. Generate an import report with accepted, rejected, duplicate, and warning counts.
7. Let an authorized user preview a sample and confirm mappings.
8. Create content drafts from valid rows.
9. Route items to the appropriate reviewer.
10. Publish only after approval and rights clearance.

### 8.3 Import safeguards

- Never allow a spreadsheet formula or cell content to execute on the server.
- Escape spreadsheet exports to reduce formula injection risks when opened in spreadsheet software.
- Limit file size, row count, column count, cell length, and processing time.
- Use transactions or chunked staging so partial failures are visible and recoverable.
- Record importer, batch, source, validation version, and outcome.
- Do not allow import fields to set privileged fields such as `published`, `verified`, `rights_state`, or `approved_by` without the corresponding authorized workflow.
- Make re-imports idempotent where possible; do not create duplicates simply because a batch is retried.
- Keep failed rows available for correction without exposing sensitive server errors.

---

## 9. OCR and scanned-document ingestion

OCR should be an assisted extraction pipeline, not an automatic publisher.

### Process

1. Upload and validate the scan/PDF under the secure upload policy.
2. Confirm that the file may legally be processed and stored.
3. Run OCR in a bounded job with timeouts and memory/page limits.
4. Preserve page references and extraction confidence where available.
5. Parse candidate question boundaries, options, numbering, formulas, and image references.
6. Compare extracted text with page images during review.
7. Mark uncertain text, mathematical notation, and diagram-dependent questions for manual review.
8. Link extracted items to source and rights records.
9. Create drafts and route them through normal verification and publication workflow.

### OCR quality rules

- Never silently fill unreadable text with a guessed word or answer.
- Preserve page number and source reference for traceability.
- Treat low-confidence extraction as a review warning, not proof of correctness.
- Check that options A/B/C/D are neither dropped nor reordered.
- Check negative words such as “NOT,” “EXCEPT,” and “LEAST,” which can reverse a question's meaning.
- Validate mathematical symbols, chemical formulas, units, subscripts, and superscripts.
- Verify that a diagram is attached to the correct question.
- Keep the original scan private and delete it according to retention and rights policy.

---

## 10. Quality assurance rules

### 10.1 Objective questions

Before a question can be marked verified:
- The question statement is complete.
- Option count and labels match the intended type.
- Correct-answer format is valid.
- There is no accidental duplicate option.
- The key is supported by an appropriate source or reviewer.
- Explanation agrees with the key.
- Units, symbols, tables, and diagrams are correct.
- Topic and exam metadata are plausible and confirmed.
- Rights permit the intended publication and processing.

### 10.2 Theory questions

Check:
- Question wording and command verbs.
- Marks and subpart structure, where available.
- Official or editorial answer source.
- Rubric and marking points, if present.
- Distinction between a verified marking scheme and an explanatory model answer.
- Age-appropriate and educationally useful language.
- Clear labelling of AI-generated or editorial material.

### 10.3 Confidence and verification labels

Suggested public labels:
- **Source-verified:** checked against a suitable identified source.
- **Editorially reviewed:** reviewed by an authorized subject reviewer, but not claimed to be an official answer key.
- **AI-generated explanation:** generated by the AI system and not independently verified unless another label says so.
- **Under review:** content has a pending correction or verification issue; avoid showing it as authoritative.
- **Source unavailable:** the source cannot currently be confirmed.

Do not use a numerical confidence percentage unless it has a documented, validated meaning.

### 10.4 Sampling and review coverage

- Require review of all answers and rights-sensitive fields before content is labelled verified/published.
- For large licensed/imported batches, a sample review may help detect systematic parsing errors, but it must not replace item-level checks required for public verified status.
- Track reviewer workload and avoid approving large batches without meaningful inspection.
- Use second-person review for high-risk collections, major answer-key changes, and disputed items.

---

## 11. Duplicate detection and taxonomy management

### Duplicate detection

Use multiple signals:
- Exact normalized question text.
- Similarity of statement and options.
- Same exam/year/subject/source page reference.
- Image checksum or perceptual similarity where appropriate.
- Human review before merging likely duplicates.

Do not automatically merge two similar questions if changes in wording, numbers, units, options, or diagrams alter the answer.

### Taxonomy governance

- Maintain canonical exam, subject, and topic records.
- Support aliases and common spelling variants for search.
- Use controlled vocabularies rather than free text wherever practical.
- Record taxonomy changes and provide a mapping process when topics are renamed or reorganized.
- Avoid assigning syllabus years or topic labels without a known basis.
- Allow a question to map to multiple topics when the curriculum supports that relationship.

---

## 12. AI-generated content workflow

AI can assist with explanations, question generation, tagging, duplicate detection, and OCR cleanup, but it must not silently establish official truth.

### Suggested states

`generated_draft` → `editor_review` → `approved_for_practice` → `published`

A separate verification state should remain available. Approval for use as original practice does not make the item an official past question.

### Required metadata

- Generation request ID.
- Model/provider and relevant version metadata.
- Prompt/template version.
- Generation timestamp.
- Source material references, if retrieval was used and retention is permitted.
- Reviewer and review outcome.
- Content type and AI-generated label.
- Known limitations or required warnings.

### AI safety and rights controls

- Do not send content to an external AI provider unless its rights and privacy rules permit that use.
- Treat source text and images as untrusted input; defend against prompt injection.
- Do not include unrelated student personal information in generation context.
- Validate the generated schema and sanitize output.
- Do not let AI-generated content automatically modify rights status or publication state.
- Keep generated practice separate from official historical questions.
- Provide a report/correction mechanism and monitor error rates.
- Review AI-generated theory answers and marking guidance before representing them as dependable model answers.

---

## 13. Content rights, takedowns, and disputes

### Rights register

Every collection should have a named owner within ExamPilot responsible for maintaining the evidence and review dates.

Record:
- Source and rights holder.
- Permission/license evidence.
- Approved uses and restrictions.
- Attribution.
- Territory and duration where relevant.
- Renewal/expiry date.
- AI processing, download, and offline permissions.
- Contact and takedown process.

### Takedown workflow

1. Receive and timestamp the complaint.
2. Identify affected content, source, versions, and uses.
3. Restrict access temporarily when a credible rights or safety concern warrants it.
4. Assign the complaint to an authorized reviewer.
5. Preserve relevant records without unnecessarily redistributing the disputed material.
6. Determine whether to restore, revise, restrict, or remove content.
7. Record the decision and rationale.
8. Notify the requester and affected internal stakeholders as appropriate.
9. Update the rights register and prevent accidental republishing from the same import batch.
10. Review whether similar content needs investigation.

Provide a visible contact/process for rights holders. Obtain qualified legal advice for disputes and jurisdiction-specific obligations.

---

## 14. Content publication and delivery rules

Before serving content to a student, the application should check:
- Publication state is `published`.
- Rights state permits the intended action.
- The user's plan/entitlement allows access, if restricted.
- The item is not withdrawn or under a blocking dispute.
- The current version is the approved published revision.
- The requested delivery mode is permitted: on-screen, download, offline, export, or AI retrieval.
- Any exam-session rules allow revealing the answer or explanation at that time.

Use separate response resources/DTOs for student-facing question data and administrative data. Never serialize the entire model and rely on the UI to hide answer keys, internal notes, or rights records.

---

## 15. Search, filtering, and coverage reporting

### Student search

Allow filtering by:
- Exam body and examination.
- Year/session.
- Subject.
- Topic.
- Question type.
- Content type.
- Availability of explanation.
- Verification label, where useful and clearly explained.

Apply pagination and query limits. Do not expose internal source records, reviewer notes, private asset paths, or answer keys through search indexes.

### Coverage reports

Admin dashboards should report:
- Count of published questions by exam body/year/subject.
- Count of years with no content or incomplete coverage.
- Count by publication, verification, and rights state.
- Number of items with missing source or topic metadata.
- Number of questions with explanations, images, or theory rubrics.
- Number of disputed, retired, or correction-required items.
- Coverage by licensed/permission category.
- Last review date and upcoming license expirations.

Never show “complete archive” solely because every year label exists. Coverage should be based on verified available content and clearly defined subject/session criteria.

---

## 16. Versioning and correction behavior

- Published questions should have a stable logical identity and an immutable revision history.
- Correcting a typo that cannot change meaning may use a lightweight reviewed revision according to policy.
- Changes to the question's meaning, options, answer key, marks, or explanation require substantive review.
- Store which revision a practice session used so historical results can be interpreted correctly.
- If a correction changes the right answer, flag affected results for review rather than silently rewriting history.
- Define whether scores are recalculated, annotated, or left as originally recorded; communicate the policy.
- Keep a reason and reviewer for every answer-key change.
- Make rollback to a prior valid revision possible.
- Never restore a revision whose rights have expired or been withdrawn without a fresh rights check.

---

## 17. Security and access control

- Enforce policies on every create, view, edit, publish, export, and delete operation.
- Separate draft access from public content access.
- Keep original source files and private imports outside the public web root.
- Validate file types, signatures, dimensions, size, and processing time.
- Prevent uploaded files from executing as scripts.
- Use random storage names and authorization-checked delivery.
- Restrict bulk export and audit its use.
- Rate-limit search and content endpoints to discourage scraping.
- Avoid exposing answer keys in page source, API payloads, hidden form fields, or client caches before permitted.
- Sanitize untrusted content before rendering; do not render imported HTML unsafely.
- Protect import jobs against CSV/XLSX formula injection, oversized rows, and parser abuse.
- Keep content source URLs and internal reviewer notes out of public responses unless intentionally public.
- Require MFA and stronger audit for privileged publishers and rights reviewers.

---

## 18. Database and implementation guidance

Suggested Laravel service boundaries:
- `QuestionImportService`
- `QuestionValidationService`
- `QuestionReviewService`
- `QuestionPublicationService`
- `ContentRightsService`
- `ContentRevisionService`
- `ContentReportService`
- `AssetIngestionService`
- `OcrProcessingService`
- `DuplicateDetectionService`
- `ContentAuditService`

Suggested supporting records, adjusted to the existing schema:
- `content_sources`
- `content_licenses` or `content_rights`
- `content_import_batches`
- `content_import_rows` or staging tables
- `question_revisions`
- `content_review_decisions`
- `content_reports`
- `content_assets`
- `content_takedown_requests`
- `content_taxonomy` pivots
- AI-generation metadata linked to generated items

These are logical suggestions, not a requirement to create a separate table for every item. Reconcile with `database.md` and keep relationships normalized without overcomplicating the first release.

Use foreign keys, unique constraints, transactions, and explicit state transitions. Add indexes based on common catalogue/search queries and the final schema.

---

## 19. API and admin interface expectations

Potential versioned endpoint families:
- `/api/v1/admin/content`
- `/api/v1/admin/content/imports`
- `/api/v1/admin/content/reviews`
- `/api/v1/admin/content/rights`
- `/api/v1/admin/content/reports`
- `/api/v1/admin/content/takedowns`
- `/api/v1/questions` for authorized student-facing retrieval

Exact routes should follow `architecture.md` and the selected Laravel route organization.

For every endpoint specify:
- Authentication and permission.
- Validation rules.
- Permitted state transitions.
- Rate limit and maximum payload.
- Audit event.
- Expected success and failure responses.
- Idempotency behavior for imports and publication actions.
- Whether the response may include answers, sources, or private assets.

Admin UI should provide:
- Filterable content list with clear status badges.
- Question preview matching the student view.
- Side-by-side source and extracted text where permitted.
- Review checklist and decision notes.
- Rights evidence and allowed-use display.
- Revision history and diff.
- Import validation report.
- Bulk actions with confirmation and permission checks.
- Correction/takedown queue.
- Coverage and license-expiry dashboards.

---

## 20. Content operations and staffing

For an initial operation, assign named responsibility even if one person performs multiple roles:
- Content acquisition/rights coordination.
- Import and data cleanup.
- Subject-matter review.
- Editorial publication.
- Correction and support triage.
- AI-generated content quality review.

Avoid self-approval for content labelled source-verified where independent review is required. Define a response target for material answer errors and rights complaints, and ensure a named person owns the queue.

---

## 21. Quality and operations metrics

Track:
- Total questions by exam/year/subject/type.
- Percentage with complete provenance and rights metadata.
- Percentage of published questions with reviewed answer keys.
- Percentage with explanations and accessible asset descriptions.
- Import rejection and duplicate rates.
- OCR correction rate and common extraction errors.
- Average time from acquisition to publication.
- User reports per thousand attempts.
- Median time to resolve an answer correction.
- Rights complaints, takedowns, and time to resolution.
- Upcoming license expirations.
- AI-generated content review rejection rate.
- Question version changes affecting historical results.

Use metrics to improve content operations, not to encourage reviewers to approve material too quickly.

---

## 22. Implementation phases

### Phase A — Minimum viable content operations
1. Exam/subject/year catalogue.
2. Question and option authoring.
3. Source/provenance and rights fields.
4. Draft/review/publish workflow.
5. Student-facing question retrieval.
6. Basic audit history and correction reports.
7. CSV import with staging and validation.

### Phase B — Quality and scale
1. Revision history and review queues.
2. Duplicate detection.
3. Better bulk import tooling.
4. Coverage dashboards and metadata completeness checks.
5. Asset management and private file delivery.
6. Rights-expiry alerts and takedown workflow.

### Phase C — Assisted ingestion and AI content
1. OCR-assisted import with human review.
2. AI-generated practice workflow.
3. Source-aware explanation management.
4. Content-quality analytics and reviewer tooling.
5. More advanced search and topic mapping.

### Phase D — Institutional and offline content
1. School-specific assignments and approved collections.
2. Content access policies by school/plan.
3. Offline pack generation only for eligible content.
4. Pack versioning, expiry, and withdrawal propagation.
5. Auditable content exports where licensed.

---

## 23. Acceptance criteria

The content-management system is ready for initial production when:
- Every published item has the required exam/subject metadata or a documented exception.
- Rights state permits the intended publication and processing.
- Unverified answers are not labelled verified.
- Source and answer revisions are traceable.
- Imported content enters a staging/review process rather than auto-publishing.
- Student responses never expose restricted admin fields or answer keys prematurely.
- Unauthorized users cannot edit, publish, export, or retrieve private content.
- Corrections and takedowns have a documented owner and workflow.
- Coverage reports accurately show gaps.
- AI-generated practice is distinguishable from official historical questions.
- Automated tests cover publication state, rights restrictions, role permissions, and answer visibility.

## 24. Decisions to finalize

- Which sources and collections can be licensed or used with permission?
- What evidence is sufficient for each rights state?
- Which question types are required for the first release?
- What qualifies as `source_verified` versus `editorially_verified`?
- Which fields are mandatory before publication?
- Which roles may review, approve, and publish each content type?
- What is the correction SLA for a materially wrong answer?
- How long may source files and OCR intermediates be retained?
- Which content can be downloaded, stored offline, or processed by external AI?
- How should a correction affect past scores and student notifications?
- Which import formats are needed for the first batch?

**Final recommendation:** treat content management as a governed editorial pipeline, not a simple CRUD screen. ExamPilot's long-term value depends on trustworthy questions, clear provenance, correct answers, appropriate rights, and a visible distinction between historical examination content and AI-generated practice.
