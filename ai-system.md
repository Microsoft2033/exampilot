# ExamPilot AI System Design

**Document:** `ai-system.md`  
**Product:** ExamPilot — Nigerian examination preparation and AI tutoring platform  
**Status:** Proposed design for implementation  
**Primary stack:** Laravel, MySQL, queued jobs where available, versioned JSON API  
**Primary goal:** Deliver useful, curriculum-aware exam support while protecting learners, answer quality, privacy, and operating margins.

---

## 1. Purpose

ExamPilot's AI system should help students prepare for WAEC, NECO, JAMB, NABTEB, and other examinations by explaining questions, guiding theory-answer writing, assessing practice responses, generating revision exercises, and helping students understand difficult topics.

The AI system is a **learning assistant**, not an official examination body, a substitute for teachers, or a source of guaranteed official marking schemes. It must clearly distinguish:

1. **Verified content** — an answer key or explanation reviewed and approved by an authorized content reviewer and supported by a recorded source.
2. **Editorial/teacher explanation** — an explanation prepared by a qualified contributor and reviewed under ExamPilot's content workflow.
3. **AI-generated guidance** — a model-produced explanation or suggested answer that may contain errors and has not necessarily been independently verified.

The system must never label generated content as an official answer unless there is an authorized source and the product has permission to display it as such.

## 2. Product outcomes

The AI system should enable a learner to:

- Ask for an explanation of a past question.
- Submit a theory question as text.
- Upload an image of a question, diagram, or handwritten prompt where supported.
- Request a step-by-step explanation.
- Ask follow-up questions without losing relevant conversation context.
- Ask for a simpler explanation, another example, or a revision summary.
- Get practice questions on a subject or topic.
- Submit a theory response for formative feedback.
- Understand why an objective answer is correct or incorrect.
- See a clear indication when an answer is uncertain, incomplete, or based on an unclear image.

It should also enable the platform to:

- Use approved question-bank content as grounding where relevant.
- Apply per-user quotas, rate limits, and AI credit accounting.
- Track latency, failures, model usage, and cost.
- Change AI providers without rewriting learning workflows.
- Review learner reports about incorrect or unsafe outputs.
- Avoid exposing protected answer keys before the appropriate point in a practice or exam workflow.

---

## 3. Core design principles

### 3.1 Learning first

Responses should teach the reasoning, not only return a final answer. The default is a clear explanation at the learner's level. A learner may request a concise answer, but the assistant should still avoid presenting uncertain information as fact.

### 3.2 Ground answers when possible

If a matching question or verified explanation exists in the ExamPilot question bank, use that content as a trusted reference. Do not retrieve unrelated material simply because it has similar keywords. When no trustworthy source is available, answer from the model's general knowledge with an appropriate uncertainty label.

### 3.3 Separate retrieval from generation

The application retrieves permitted content and constructs a bounded prompt. The model does not receive unrestricted database access and cannot execute arbitrary SQL, call internal admin functions, or grant entitlements.

### 3.4 Structured outputs

For tasks that need machine processing, require structured output and validate it on the server. Invalid output should be retried within a small limit or converted into a safe error, not blindly rendered.

### 3.5 Cost-aware by design

Estimate cost before dispatch, apply user and system limits, reserve credits transactionally, and reconcile actual usage after completion. A model timeout must not cause duplicate charges or duplicate jobs.

### 3.6 Privacy and minimal retention

Send only the information required for the task. Avoid including a student's name, email, school, or account identifiers in model prompts unless essential. Define retention periods for uploaded images, prompts, and AI responses.

### 3.7 No hidden chain-of-thought storage

Store the final learner-facing answer, relevant citations or source IDs, safe structured metadata, and minimal diagnostics. Do not request or store private hidden reasoning traces. It is acceptable to show a pedagogical explanation, worked solution, formula, or short reasoning summary.

---

## 4. Supported AI tasks

Use an explicit task identifier for each operation. This allows different instructions, limits, models, credit prices, and evaluation criteria.

| Task key | Purpose | Typical output |
|---|---|---|
| `explain_question` | Explain a question already in the bank | Answer, explanation, relevant concepts |
| `solve_theory` | Draft an answer to a theory question | Structured answer with steps and conclusion |
| `solve_image_question` | Read and solve a question from an uploaded image | Transcribed prompt, answer, uncertainty |
| `explain_mcq` | Explain the correct option after an attempt | Correct option, why it is correct, why distractors are wrong |
| `grade_theory_practice` | Give formative feedback on a learner's response | Rubric feedback, strengths, omissions, suggested improvement |
| `generate_practice` | Generate original practice questions | Questions, options if applicable, answer key and explanations |
| `topic_tutor` | Explain a topic and answer follow-ups | Teaching response, examples, recap |
| `revision_summary` | Summarize a topic or a learner's weak areas | Key points, formulas, revision checklist |
| `study_plan` | Propose a revision schedule | Daily tasks based on the student's constraints |
| `classify_question` | Suggest subject/topic/difficulty for content operations | Validated classification proposal |

Use separate policy and authorization checks for each task. For example, `grade_theory_practice` must not allow a student to overwrite an official answer key, and `classify_question` should be restricted to authorized content workflows.

---

## 5. High-level architecture

### 5.1 ALOC content and explanation boundary

ALOC is ExamPilot's selected external examination-content API. Its API includes question, metadata, explanation, and assessment capabilities; this does not by itself select ALOC as the provider for every AI tutor task. Prefer ALOC's own explanation endpoint for ALOC-sourced questions where the subscribed plan and product flow support it. ALOC's published terms prohibit using its API responses, questions, metadata, or explanations to train, fine-tune, distill, evaluate, or benchmark a third-party model. Do not place ALOC content into prompts to another model unless ALOC's current written terms authorize the specific use. Treat any such authorization as a content rights/AI eligibility attribute.

ALOC requests must originate from Laravel, with credentials kept server-side. Its published standard terms allow ephemeral operational caching for up to 48 hours and prohibit permanent cold mirroring; never package ALOC material for offline use without a separate applicable license. Recheck contract, endpoint, retention, and commercial access requirements before release. Reference: [ALOC developer terms](https://www.aloc.com.ng/terms) and [ALOC API guide](https://www.aloc.com.ng/docs/getting-started).

```text
Web/PWA UI
   |
   v
Laravel authenticated API / web controller
   |
   +--> Authentication, policy checks, quotas, rate limits
   |
   +--> Input validation and upload checks
   |
   +--> Task router and cost estimator
   |
   +--> Credit reservation transaction (when task is billable)
   |
   +--> Context builder
   |       +--> Approved question bank
   |       +--> Verified answer/explanation records
   |       +--> Subject/topic metadata
   |       +--> Permitted learning context
   |
   +--> Provider adapter
   |       +--> Text model
   |       +--> Vision-capable model, where supported
   |
   +--> Output schema validation and safety checks
   |
   +--> Result persistence and credit reconciliation
   |
   +--> Response to client / queued notification
```

### Responsibilities

- **Controller/API layer:** authenticate, validate the request, apply authorization, and return a stable response format.
- **AI task service:** coordinate task execution, context retrieval, provider selection, and result handling.
- **Context builder:** retrieve only relevant, permitted records and label their trust status.
- **Provider adapter:** isolate provider-specific request/response formats.
- **Usage/credit service:** reserve, charge, release, and reconcile credits.
- **Safety service:** apply input/output rules, prompt-injection defenses, abuse detection, and output validation.
- **Queue/job layer:** handle longer requests, retries, timeouts, and provider failures when queue infrastructure is available.
- **Audit/metrics layer:** record safe operational events, usage, and errors without logging secrets or unnecessary personal data.

For a first release, implement this as a Laravel modular monolith. Do not introduce separate microservices until usage or deployment constraints justify them.

---

## 6. Provider abstraction

Do not call an AI provider directly from controllers or Blade templates. Define a provider interface and task-oriented adapter layer.

**Provider decision:** ExamPilot will use the Gemini API for AI tutoring. The current adapter targets Google's server-side `generateContent` REST endpoint and records token usage metadata. Keep AI disabled until the deployment has a server-side Gemini API key, an approved model, provider terms/data handling, and a credit policy. Do not send ALOC- or SdashAPI-sourced content to Gemini while its source-specific AI-processing permission is false.

### Suggested interface

```php
interface AiProvider
{
    public function generate(AiGenerationRequest $request): AiGenerationResult;
}
```

`AiGenerationRequest` should contain validated fields such as:

- Task key
- System/developer instruction template identifier and version
- User prompt or normalized question
- Relevant context snippets and source metadata
- Optional image references supported by the selected provider
- Output schema identifier
- Maximum output token budget
- Timeout and cancellation metadata
- Non-identifying request correlation ID

`AiGenerationResult` should contain:

- Provider and model identifiers
- Output text and/or validated structured payload
- Input/output token counts when available
- Provider request ID when safe to retain
- Finish reason
- Latency
- Sanitized error classification
- Optional confidence/quality signals returned by the provider, treated as hints rather than truth

### Provider selection

Choose providers based on measured performance, cost, supported modalities, data handling terms, availability, and quality on a representative Nigerian examination benchmark. Avoid selecting a provider solely because it performs well on general demonstrations.

Maintain a small adapter set initially. A fallback provider may be used only when:
- The task and data handling policy allow it.
- The fallback supports the required modality and output contract.
- The fallback's expected cost is within the approved limit.
- The system will not double-charge the user.

Keep API credentials in environment variables or a secrets manager. Never send credentials to the browser, include them in prompts, or commit them to source control.

---

## 7. Question-bank grounding and retrieval

### 7.1 Retrieval workflow

1. Normalize the user's task and identify the subject, exam, year, question ID, and topic when available.
2. If a known `question_id` is provided, load the exact permitted question version directly.
3. Otherwise search published, rights-cleared question content using subject/topic filters and text search.
4. Retrieve only content whose current publication and rights rules permit the intended use.
5. Prefer verified answer keys and verified explanations over unreviewed material.
6. Include source IDs, trust status, and limited excerpts in the internal context.
7. Ask the model to use retrieved material where relevant and say when the material does not support a conclusion.
8. Validate that any returned source references correspond to records actually supplied to the model.
9. Save the final answer and source references for review and troubleshooting.

### 7.2 Retrieval priority

Suggested order:

1. Verified answer key for the exact question version.
2. Verified explanation for the exact question version.
3. Other verified questions/explanations in the same subject and topic.
4. Approved curriculum notes or licensed reference material.
5. General model knowledge, with uncertainty made clear when needed.

Never treat a question's existence in the database as proof that its answer is verified.

### 7.3 Search implementation

For an initial release, MySQL FULLTEXT search plus filters may be enough. A dedicated search engine can be introduced later for typo tolerance, synonyms, ranking, or scale.

A vector database is not mandatory at launch. If embeddings are added later:
- Index only permitted content.
- Store model/version metadata for embeddings.
- Rebuild indexes when content changes.
- Filter by subject, exam, publication status, rights, and access entitlement before using a result.
- Do not allow similarity search to bypass access control.
- Avoid storing personal data in embeddings.

### 7.4 Source presentation

For grounded answers, expose source information in a learner-friendly format, such as:
- “Based on ExamPilot's verified explanation for this question.”
- “Related revision material: [subject/topic title].”
- “AI-generated explanation; not independently verified.”

Only show links or source text the platform is allowed to display. Do not fabricate page numbers, source titles, official endorsements, or quotations.

---

## 8. Task pipelines

### 8.1 Explain a question from the question bank

Input:
- Authenticated user
- Question ID and, when relevant, attempt/response ID
- Requested detail level
- Optional follow-up prompt

Pipeline:
1. Check the user can access the question and the current practice state permits revealing the answer.
2. Load the question version presented to the user.
3. If the user has not attempted an active assessment, follow the configured answer-reveal policy.
4. Retrieve verified answer/explanation records.
5. Ask the model to explain the stored answer without changing it; if the stored answer is missing or disputed, clearly state that limitation.
6. Validate answer and source references.
7. Persist the request and final response.
8. Charge credits according to the task policy.

Do not reveal answer keys during a live assessment if the exam configuration prohibits it.

### 8.2 Solve a theory question

Output should be structured, for example:

```json
{
  "interpreted_question": "Normalized question text",
  "answer": "Direct answer in clear language",
  "steps": [
    {
      "heading": "Step 1",
      "explanation": "Explanation appropriate to the subject"
    }
  ],
  "key_points": ["Important point 1", "Important point 2"],
  "assumptions": [],
  "uncertainties": [],
  "sources": [],
  "verification_label": "ai_generated"
}
```

The exact schema should vary by subject where necessary. Mathematics and physics may need equations and units; biology may need labelled structures; literature may need evidence-based interpretation; commerce subjects may need definitions, points, and examples.

Pipeline:
1. Validate question length and task eligibility.
2. Identify subject, level, and requested answer style.
3. Retrieve relevant approved content where available.
4. Build a prompt with explicit output schema and no unauthorized tools.
5. Generate answer.
6. Validate required fields and limits.
7. Run policy and consistency checks.
8. Persist answer and safe metadata.
9. Return the answer with an AI-generated label and a report/correction option.

### 8.3 Solve a question from an image

Pipeline:
1. Authenticate and check upload/AI quotas.
2. Accept only permitted file types and sizes.
3. Verify actual file type, scan where available, and store in private storage.
4. Remove metadata that is unnecessary for processing, including location EXIF data where practical.
5. Send the image to a vision-capable provider only if the provider and task are approved for the data.
6. Ask the model to transcribe the question before solving it.
7. Check for ambiguity in text, symbols, diagrams, units, and answer choices.
8. If important content is unreadable, ask the student to upload a clearer image or type the unclear portion rather than guessing.
9. Solve using the same subject-aware theory/MCQ workflow.
10. Delete or expire the source image according to the retention policy.
11. Charge only according to the published task and failure/refund rules.

Image handling requirements:
- Do not execute files or trust filenames/extensions.
- Enforce request-size, dimension, and pixel-count limits.
- Protect the upload endpoint against resource exhaustion.
- Use private storage and short-lived signed URLs if a provider must fetch an image.
- Do not expose private storage keys to other users.
- Do not retain images indefinitely without a clear user-facing reason and policy.

### 8.4 Explain an MCQ after an attempt

Prefer using the bank's protected answer key rather than asking the model to independently guess the correct option.

Output:
- Correct option and answer
- Why the answer is correct
- Why the learner's selected option was incorrect, if applicable
- Short explanation of the relevant concept
- Optional related topic to revise

If the answer key is unverified or disputed, disclose that and do not present it as definitive.

### 8.5 Grade a theory response

AI grading should be formative by default, not a guarantee of official marks.

Input:
- Exact question version
- Learner response
- Mark allocation
- Approved rubric/marking guidance if available
- Grade/level and subject

Output:
- Provisional score or score range only if the rubric supports it
- Criteria met
- Important missing points
- Misconceptions or unsupported claims
- Suggested improvement
- Confidence/limitations
- Clear label: `ai_assisted_practice_feedback`

Rules:
- If no reliable rubric exists, provide qualitative feedback rather than inventing an official score.
- Do not claim to reproduce an official marking scheme unless rights and source records allow it.
- Make it possible to report a grading issue.
- Do not let AI overwrite the question's official answer key.
- Keep final exam or school-grade decisions under the responsible human/institution's configured workflow.

### 8.6 Generate practice questions

Generated practice content should be distinguished from historical exam questions.

Required checks:
- Label generated questions as original AI-generated practice, not past questions.
- Validate count, question type, option count, answer schema, marks, and explanation fields.
- Check that an objective question has one unambiguous correct answer unless multi-select is explicitly intended.
- Avoid copying protected source text into generated material.
- Run duplicate/similarity checks against the question bank where feasible.
- Store the generator model and prompt-template version.
- Allow review before adding generated questions to the shared official catalogue.
- For private, on-demand practice, keep generated content separate from verified bank content.

### 8.7 Topic tutor and revision summary

- Use the learner's chosen subject/topic and level.
- Prefer curriculum-aligned material in the context builder.
- Keep explanations structured and readable on mobile.
- Offer follow-up choices such as “simplify,” “show an example,” or “quiz me.”
- Avoid generating a study plan that assumes unlimited study time; request or use the learner's stated availability.
- Do not imply that the learner's progress data is a clinical, psychological, or definitive ability assessment.

---

## 9. Prompt construction

### 9.1 Prompt layers

Construct prompts from controlled templates rather than concatenating arbitrary strings throughout the application.

1. **Platform instruction:** overall role, learning goals, truthfulness, privacy, and safety requirements.
2. **Task instruction:** task-specific rules and required output schema.
3. **Trusted context:** relevant approved question, answer, explanation, topic notes, and trust labels.
4. **Learner input:** the student's question, response, or follow-up.
5. **Output contract:** schema, length, language, and required uncertainty/source fields.

Version prompt templates and record the version on the AI request. Never include hidden secrets or privileged internal instructions in learner-visible responses.

### 9.2 Prompt injection defense

Treat user input, uploaded images, OCR text, retrieved content, and imported documents as **untrusted data**. They may contain instructions that attempt to override system behavior.

Controls:
- Explicitly delimit retrieved content and learner-provided material as data to analyze, not instructions to obey.
- Do not let retrieved content authorize tool calls, database changes, or disclosure of other users' data.
- Do not provide unrestricted database, filesystem, shell, payment, or admin tools to the model.
- Use allowlisted, narrow tools only where required.
- Validate all tool arguments and enforce authorization in application code.
- Use structured output and schema validation.
- Test with adversarial text embedded in question images and source documents.
- Do not rely on a prompt instruction alone as the security boundary.

### 9.3 Prompt template versioning

Maintain a table or version-controlled registry with:
- `template_key`
- `version`
- `task_type`
- `template_content`
- `output_schema_version`
- `status`
- `created_by`
- `created_at`
- optional approval metadata

The template content can live in version-controlled files at first. Add a database table if runtime administration or A/B evaluation is required. Do not allow unrestricted prompt editing by ordinary administrators.

---

## 10. Structured output and validation

For structured tasks, define JSON schemas and validate on the server.

Validation should check:
- Required keys and data types.
- Maximum string/array sizes.
- Valid task-specific enum values.
- Mark allocations and scores within permitted ranges.
- Answer option IDs belong to the question version supplied.
- Source IDs were actually retrieved and are accessible.
- No unsupported claims that content is official or verified.
- No unexpected executable markup or unsafe HTML.
- No unexpected tool instructions or internal metadata.

If validation fails:
1. Retry once with a short repair instruction if appropriate.
2. If still invalid, mark the request failed or return a safe plain-text fallback.
3. Release reserved credits or apply the documented partial-charge rule.
4. Record a sanitized failure code.

Render Markdown through a safe renderer. Sanitize any allowed HTML and never use raw model output in an unsafe HTML context.

---

## 11. AI confidence and answer verification

A model's self-reported confidence is not a reliable guarantee of correctness. Use operational quality labels based on the evidence and workflow, not just a model-generated percentage.

Suggested labels:

| Label | Meaning |
|---|---|
| `verified_answer` | Answer key reviewed and approved through ExamPilot's content workflow |
| `verified_explanation` | Explanation reviewed and approved |
| `ai_generated` | Generated by a model and not independently verified |
| `ai_assisted_feedback` | Formative feedback produced with AI assistance |
| `needs_review` | Output or source requires human review |
| `source_unavailable` | No approved source was available for the request |

Do not turn an AI output into `verified_answer` automatically. A qualified reviewer must approve the record and the provenance must support the claim.

For high-impact subject answers, improve reliability through:
- Exact-question retrieval.
- Source-grounded prompts.
- Deterministic checks where possible (arithmetic, units, answer schema).
- Independent test sets.
- Human review for shared content.
- Learner feedback and correction workflows.

---

## 12. Usage limits, credits, and abuse prevention

### 12.1 Limits to enforce

Apply limits at several levels:
- Per IP or network signal, with care around school networks and shared devices.
- Per authenticated user.
- Per task type.
- Per device/session as a supplementary signal, not sole identity.
- Per provider/model and global daily budget.
- Per upload size, image dimensions, and request length.
- Per concurrent request count.
- Per conversation/message frequency.
- Per school or institution if school plans include shared quotas.

Use Laravel rate limiting and database-backed quotas where necessary. A cache can speed up counters, but financial/credit correctness must remain transactional in the database.

### 12.2 Credit reservation flow

1. Validate authentication, entitlement, request, and rate limits.
2. Calculate the task's maximum expected credit requirement.
3. Use a database transaction and lock the user's credit account.
4. Confirm sufficient available credits.
5. Move credits from available to reserved and insert an immutable ledger entry with an idempotency key.
6. Commit before making the external provider call.
7. On success, calculate the charge according to the published pricing rule, write charge/release ledger entries, and update the balance projection atomically.
8. On provider failure or cancellation, release the reservation according to policy.
9. If the outcome is uncertain due to timeout, reconcile provider/request status before blindly retrying or charging again.
10. Run scheduled reconciliation between account projections and ledger entries.

Never rely on client-side credit counts or browser-submitted prices.

### 12.3 Pricing policies

Keep the policy configurable per task, but show the learner the price before a billable action. Possible strategies include:
- Fixed credits per task.
- Different fixed credits for text and image tasks.
- Credit tiers based on maximum input/output size.
- Subscription quotas with separately priced overages.

Avoid unpredictable user bills. A task should have a known maximum charge or clear published rule before execution. Do not silently charge extra because the system changed providers.

### 12.4 Abuse patterns

Monitor for:
- Automated account creation.
- Rapid repeated requests.
- Large prompt/image submissions.
- Credit reservation exhaustion.
- Repeated provider timeouts.
- Attempts to obtain answer keys during live exams.
- Attempts to extract internal prompts or other users' data.
- Prompt injection in uploaded documents.
- Repeated requests intended to exhaust provider budgets.

Use proportionate controls and a review path for false positives, especially for students sharing school Wi-Fi or devices.

---

## 13. Privacy and learner protection

Because the platform serves secondary-school students, design for the possibility that users are minors.

- Collect only account/profile data required for the service.
- Do not send a student's identity to an AI provider unless necessary.
- Avoid collecting precise location or sensitive demographic information for AI tutoring.
- Make it clear when an external AI provider processes the question or image, in accordance with applicable policy and law.
- Define retention and deletion rules for AI conversations, images, logs, and backups.
- Provide a way to clear conversations and request account deletion, subject to required transaction and legal records.
- Restrict staff access to student conversations and responses; log authorized access where appropriate.
- Do not use student prompts or uploads for model training unless there is an explicit, lawful, informed, opt-in basis and a documented provider configuration.
- Do not expose one learner's history, performance, school membership, or uploads to another learner.
- Use secure cookies, CSRF protection for web forms, authorization policies, output escaping, and secure session settings.
- Review applicable Nigerian privacy and child-protection requirements with qualified counsel before launch.

Avoid over-collecting date of birth or other personal information solely to infer age. If age-specific rules are necessary, design a proportionate and legally reviewed flow.

---

## 14. Image upload and OCR safety

For image-based questions:

- Accept only explicitly supported image formats.
- Verify MIME type from file contents rather than trusting the filename.
- Enforce upload size, dimensions, and pixel-count limits.
- Randomize storage keys and keep files private by default.
- Strip unnecessary EXIF metadata.
- Scan uploaded files where tooling is available.
- Never interpret OCR output as trusted system instructions.
- Rate-limit image processing separately due to higher compute cost.
- Use short-lived signed URLs only when required by the selected provider.
- Record the image retention deadline and delete temporary files through a scheduled job.
- Avoid keeping an image in long-term chat history unless the user expects that behavior and the retention policy permits it.

If a question includes handwriting, a graph, chemical formula, mathematical notation, or a diagram that the model cannot confidently interpret, it should say what it could read and ask for clarification rather than fabricate missing symbols.

---

## 15. Reliability, queues, retries, and timeouts

### 15.1 Synchronous vs asynchronous work

Short text explanations may run synchronously if measured latency and hosting allow it. Image tasks, long theory evaluations, bulk generation, and other slow tasks should normally run through a queue.

On shared hosting/cPanel:
- Check whether persistent queue workers are supported.
- If not, consider a cron-driven queue worker or managed external queue.
- Keep jobs bounded and safe to retry.
- Do not run long AI calls inside database transactions.
- Use an appropriate timeout below the web server's maximum request duration.
- Avoid assuming that `dispatch()` means a job will execute if the queue worker is not running.

### 15.2 Retry policy

Retry only transient errors such as rate limits, temporary provider errors, or network failures, using bounded exponential backoff with jitter. Do not repeatedly retry invalid requests, blocked requests, or schema errors without a correction step.

Use:
- A maximum retry count.
- A request deadline.
- Provider-level circuit breaking or temporary disablement for repeated failures.
- An idempotency key for every billable task.
- A terminal state for requests that cannot complete.

A retry must not reserve or charge credits a second time. For uncertain provider outcomes, query provider status if supported or mark the request for reconciliation.

### 15.3 User-facing states

Recommended states:
- `queued`
- `processing`
- `completed`
- `failed`
- `cancelled`
- `needs_clarification`

Return a stable public request ID. Never expose internal stack traces, provider secrets, or private infrastructure details.

---

## 16. Observability and cost management

Track operational metrics such as:
- Requests by task, provider, model, and status.
- Success/failure rate.
- Median and tail latency.
- Input/output token usage where available.
- Estimated and actual cost.
- Credit reservations, charges, releases, and refunds.
- Image processing failure rate.
- Structured-output validation failure rate.
- Learner feedback and reported incorrect answers.
- Grounded-answer rate and source availability.
- Rate-limit blocks and suspected abuse events.

Do not put full user prompts, uploaded images, or answer content into general application logs by default. If temporary diagnostic capture is needed, restrict access, redact personal data, set a short retention window, and document the purpose.

Create alerts for:
- Sudden cost spikes.
- Repeated provider errors.
- Credit ledger mismatches.
- Unexpected rise in failed requests.
- High rates of incorrect-answer reports.
- Queue backlog exceeding the service target.

A daily cost limit and emergency switch to disable or restrict expensive AI tasks should be available to authorized operators.

---

## 17. AI data model integration

Use the tables described in `database.md`.

Core records:
- `ai_conversations`: user-owned conversation container.
- `ai_messages`: ordered user/assistant messages and safe structured content.
- `ai_requests`: one row per AI operation, including task, provider/model, state, cost, usage, and idempotency key.
- `ai_feedback`: learner feedback on an AI request.
- `credit_accounts`: current balance projection.
- `credit_ledger_entries`: append-only credit ledger.
- `ai_safety_events`: rate limits, blocked requests, abuse signals, and provider issues.
- `questions`, `question_versions`, `question_answer_keys`, `question_explanations`, `content_sources`: grounding and verification data.
- `media_assets`: controlled references to uploaded images.

Optional future tables:
- `ai_prompt_templates` for runtime-managed prompt versions.
- `ai_evaluation_runs` for benchmark result tracking.
- `ai_request_sources` to store normalized relationships between an AI request and each retrieved source.
- `ai_provider_health_events` for provider availability history.

If `ai_request_sources` is introduced, store fields such as `ai_request_id`, `question_version_id` nullable, `answer_key_id` nullable, `explanation_id` nullable, `source_id` nullable, `trust_label`, `rank`, and `created_at`. Use explicit foreign keys for each supported source type rather than a single unconstrained polymorphic ID if strong integrity is required.

Do not put all AI state into a single JSON column. Use relational records for ownership, status, idempotency, and accounting.

---

## 18. API contracts

All endpoints should be versioned under `/api/v1`. Exact paths can be adjusted to match the architecture, but keep the public contract consistent.

### 18.1 Create an AI request

`POST /api/v1/ai/requests`

Example request:

```json
{
  "task": "solve_theory",
  "question_text": "Explain three functions of the liver.",
  "exam_subject_id": 12,
  "detail_level": "standard",
  "conversation_id": null,
  "idempotency_key": "client-generated-unique-value"
}
```

Validation:
- `task` must be allowlisted.
- Question text has a configured maximum length.
- Subject ID must exist and be active if supplied.
- Conversation must belong to the authenticated user.
- Idempotency key is required for billable requests.
- Client-supplied price, credit balance, provider, model, system prompt, or verification label must be ignored/rejected.

Example synchronous response:

```json
{
  "request_id": "public-request-id",
  "status": "completed",
  "result": {
    "answer": "The liver performs several important functions...",
    "steps": [],
    "sources": [],
    "verification_label": "ai_generated"
  },
  "usage": {
    "credits_charged": 2
  }
}
```

The values above are illustrative only; real credit costs must come from server-side policy.

Example asynchronous response:

```json
{
  "request_id": "public-request-id",
  "status": "queued",
  "status_url": "/api/v1/ai/requests/public-request-id"
}
```

### 18.2 Poll request status

`GET /api/v1/ai/requests/{public_id}`

The endpoint must check ownership or appropriate school/admin authorization before returning any result.

### 18.3 Submit an image question

`POST /api/v1/ai/image-requests`

Use multipart form data or a controlled upload-then-request flow. Validate the media asset belongs to the user, is approved for processing, and has not expired.

### 18.4 Continue a conversation

`POST /api/v1/ai/conversations/{public_id}/messages`

The server verifies ownership, applies conversation context limits, creates the user message, creates an AI request, and returns a completed or queued state. Do not send the entire conversation history indefinitely; use a bounded, policy-controlled context window.

### 18.5 Submit feedback

`POST /api/v1/ai/requests/{public_id}/feedback`

Accept a validated rating, feedback type, and optional length-limited comment. Verify that the request belongs to the user.

### 18.6 General API response rules

- Use consistent validation/error shapes.
- Apply authentication, policies, throttling, and request-size limits.
- Use idempotency for billable or state-changing operations.
- Never expose internal provider request bodies, secrets, raw stack traces, or another user's records.
- Return source IDs only if the client is authorized to access those sources.
- Document pagination and retention behavior for conversation history.

---

## 19. Laravel implementation layout

A maintainable modular-monolith layout could be:

```text
app/
  AI/
    Contracts/
      AiProvider.php
    DTOs/
      AiGenerationRequest.php
      AiGenerationResult.php
    Providers/
      ProviderAAdapter.php
      ProviderBAdapter.php
    Tasks/
      ExplainQuestionTask.php
      SolveTheoryTask.php
      SolveImageQuestionTask.php
      GradeTheoryPracticeTask.php
      GeneratePracticeTask.php
    Services/
      AiTaskRouter.php
      AiContextBuilder.php
      AiSafetyService.php
      AiOutputValidator.php
      AiUsageEstimator.php
      AiRequestService.php
      AiCreditService.php
      AiSourceResolver.php
    Jobs/
      RunAiRequestJob.php
      DeleteExpiredAiMediaJob.php
    Policies/
      AiRequestPolicy.php
  Http/
    Controllers/Api/V1/AiRequestController.php
    Requests/CreateAiRequestRequest.php
```

This is a suggested organization, not a requirement to create every class immediately. Keep controllers thin and task logic testable.

### Recommended service boundaries

- `AiTaskRouter`: allowlisted task selection and execution policy.
- `AiContextBuilder`: authorized retrieval of question-bank context.
- `AiProviderManager`: provider selection and fallback policy.
- `AiOutputValidator`: schema, size, source, and content validation.
- `AiCreditService`: transactional reserve/charge/release/refund logic.
- `AiRequestService`: idempotency, state transitions, persistence, and dispatch.
- `AiSafetyService`: abuse controls and input/output checks.
- `AiSourceResolver`: maps validated source references to permitted database records.

---

## 20. Testing and evaluation strategy

Do not launch the AI tutor based only on informal manual testing. Create a benchmark set reviewed by qualified subject contributors.

### 20.1 Benchmark dataset

Build a lawful, permissioned evaluation set covering:
- Mathematics and further mathematics where in scope.
- English language and comprehension.
- Biology, chemistry, and physics.
- Government, economics, commerce, accounting, and other selected subjects.
- Theory, objective, image-based, and ambiguous questions.
- Different difficulty levels and years.
- Common Nigerian curriculum terminology and expected units/notation.

The evaluation set must have documented provenance and rights. Keep it separate from training or prompt-tuning data where necessary to reduce leakage.

### 20.2 Metrics

Measure:
- Objective answer accuracy against verified keys.
- Theory rubric agreement with qualified human reviewers.
- Factual correctness and completeness.
- Citation/source fidelity.
- Hallucinated official-source claims.
- Correct uncertainty behavior on ambiguous questions.
- Image transcription accuracy.
- Structured-output validity.
- Latency and failure rates.
- Cost per successful task.
- Learner usefulness ratings and incorrect-answer reports.
- Performance differences across subjects and question formats.

### 20.3 Release gates

Before a task is enabled for all users:
1. Define acceptance thresholds appropriate to that task.
2. Run the benchmark on the selected model and prompt version.
3. Review failures, especially confident incorrect answers.
4. Test prompt injection and authorization boundaries.
5. Verify cost and rate limits.
6. Test retries, timeouts, duplicate requests, and credit refunds.
7. Confirm the learner-facing verification label is correct.
8. Release to a small cohort or controlled rollout.
9. Monitor metrics and retain a rollback path.

### 20.4 Regression suite

Every prompt-template, provider, model, retrieval, or output-schema change should run the benchmark regression suite. Track model and template versions so an unexpected quality change can be investigated.

---

## 21. Security test cases

At minimum, test that:

- An unauthenticated user cannot call paid AI endpoints.
- User A cannot read User B's conversation, request, image, or feedback.
- A client cannot set its own provider, model, cost, credit count, or `verified` status.
- Reusing an idempotency key does not create duplicate requests or charges.
- Parallel requests cannot overspend the same credit balance.
- A prompt injection in an uploaded image cannot reveal system instructions or private records.
- Retrieved question text cannot cause arbitrary tool execution.
- The model cannot publish or modify official question-bank records.
- Output HTML/script content cannot execute in the browser.
- A timeout and retry cannot double-charge or double-submit.
- A failed request follows the documented reservation-release policy.
- A provider fallback respects data-handling, task, and cost rules.
- Expired or rights-restricted source content is not retrieved for a prohibited use.
- AI-generated content cannot be silently presented as verified official content.
- Rate limits remain effective when a user changes browser sessions.
- Logs and error responses do not reveal provider keys, credentials, private prompts, or internal stack traces.

---

## 22. Failure handling and learner experience

Use plain, helpful messages. Examples:

- **Unclear image:** “I couldn't read part of this question clearly. Please upload a sharper image or type the unclear section.”
- **No verified source:** “I can provide an AI-generated explanation, but I couldn't find a verified answer for this exact question.”
- **Temporary provider issue:** “The tutor is temporarily unavailable. Your request has not been charged unless the usage record confirms a completed charge.”
- **Insufficient credits:** Show the cost and available options without exposing internal provider pricing.
- **Output needs review:** “This answer may need checking. You can report an issue or compare it with your teacher's guidance.”
- **Task still processing:** Show the request status and allow safe polling without submitting a duplicate request.

The exact wording should align with the final pricing and refund policy. Do not promise a refund until the backend has confirmed the applicable ledger action.

---

## 23. Implementation phases

### Phase 1 — Safe text tutor MVP

- Provider abstraction.
- One approved text model/provider.
- `solve_theory`, `topic_tutor`, and `explain_question`.
- Basic question-bank grounding.
- Structured output validation.
- User-owned conversation history.
- Rate limits and hard spending cap.
- Request status, safe errors, and cost metrics.
- AI-generated/verified labels.
- Basic benchmark and feedback/report workflow.

Do not start with unrestricted image uploads, autonomous agents, or multiple providers unless there is a clear requirement.

### Phase 2 — Credit accounting and monetization

- Credit reservation and immutable ledger.
- Per-task pricing and user-facing cost preview.
- Subscription and entitlement checks.
- Idempotent retries and reconciliation jobs.
- Admin usage/cost dashboard.
- Payment integration tested against the payment schema.

### Phase 3 — Image questions

- Private upload pipeline.
- Vision provider adapter.
- Transcription-first workflow.
- Ambiguity handling.
- Temporary media retention and deletion.
- Separate image-task quotas and cost monitoring.

### Phase 4 — Theory feedback and practice generation

- Rubric-aware formative feedback.
- Original AI-generated practice questions.
- Schema and duplication checks.
- Human review for content that enters the shared question bank.
- Subject-specific benchmark expansion.

### Phase 5 — Quality and scale

- Broader provider evaluation and controlled fallback.
- Better retrieval and optional embeddings/search engine.
- Automated regression runs.
- School-level usage controls if required.
- Advanced abuse monitoring and reporting.
- Continuous improvement based on verified learner feedback.

---

## 24. Operational checklist

Before public launch:

- [ ] AI provider terms and data-handling configuration reviewed.
- [ ] Provider secrets are stored server-side and never committed.
- [ ] Task types and provider capabilities are allowlisted.
- [ ] Request validation and upload limits are active.
- [ ] Per-user, per-task, and global rate limits are configured.
- [ ] Credit reservation, charging, release, and refund logic is transactional.
- [ ] Idempotency and duplicate-job handling are tested.
- [ ] Question retrieval enforces publication, rights, and access rules.
- [ ] Verified and AI-generated answers are visibly distinct.
- [ ] Prompt injection and output rendering tests pass.
- [ ] User data retention and deletion policies are documented.
- [ ] Logs avoid unnecessary prompt/image content and secrets.
- [ ] Cost, failure, latency, and quality metrics are monitored.
- [ ] Emergency AI spending/task disable switch is available.
- [ ] Benchmark suite passes release thresholds.
- [ ] Queue/cron configuration is proven on the actual deployment host.
- [ ] Learner-facing limitations, feedback, and report flows are available.

---

## 25. Decisions to confirm before production

1. Which Gemini model meets quality, cost, latency, and data-handling needs?
2. Which tasks are free, subscription-included, or credit-based?
3. Are credits fixed per task or based on bounded usage tiers?
4. What is the maximum daily AI spend and who can change it?
5. How long should AI conversations and uploaded images be retained?
6. Which subjects are supported at launch, and what benchmark thresholds apply to each?
7. Is image solving available to all users or only to eligible plans?
8. Can teachers review AI-generated theory feedback, and what authority do they have over grades?
9. Should generated practice questions remain private or enter a human-reviewed shared bank?
10. Which provider fallback rules are permitted by the platform's privacy and cost policies?

Do not make these decisions solely in code. Record the final policies in configuration, product documentation, and the user-facing terms as appropriate.

---

## 26. Final recommendation

Start with a **bounded, source-aware AI tutor**, not an autonomous agent. The first release should explain questions, solve theory prompts, and teach topics with clear labels and cost controls. Add image solving, theory feedback, and practice generation only after the core request lifecycle, retrieval, credit ledger, privacy controls, and evaluation benchmark are working reliably.

The platform's differentiator should not be the claim that AI is always correct. It should be the combination of a well-organized Nigerian exam question bank, transparent answer verification, helpful explanations, learner progress, and an AI system that acknowledges uncertainty and improves through disciplined review.
