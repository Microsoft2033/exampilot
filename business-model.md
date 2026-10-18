# ExamPilot Business Model

**Project:** ExamPilot  
**Market:** Nigeria, with potential expansion to other West African examination markets  
**Product:** Web platform and Progressive Web App (PWA) for exam preparation, past-question practice, mock exams, AI tutoring, and institutional learning  
**Status:** Business-model proposal for validation; prices below are hypotheses, not final commitments

---

## 1. Executive summary

ExamPilot helps Nigerian students prepare for WAEC, NECO, JAMB, NABTEB, and other relevant examinations using a structured question bank, practice tools, exam simulations, learning analytics, and an AI tutor.

The business should combine accessible free learning with several optional ways to pay. The intended model is **hybrid monetization**:

1. Free access to a useful selection of learning features.
2. Individual subscriptions for broader access and progress tools.
3. Exam- or subject-specific packages for focused preparation.
4. Separately metered AI credits for AI-intensive features.
5. School and institutional plans for managed groups of learners.
6. Carefully evaluated partnerships and sponsorships, provided they do not compromise student trust or learning quality.

The product should be valuable even to a learner who never pays. Paid features should improve convenience, depth, practice volume, and personalized support—not mislead students into thinking payment guarantees examination success.

## 2. Target customers and users

### 2.1 Primary customer segments

**Individual students and candidates**
- Secondary-school students preparing for school and external examinations.
- Candidates preparing for JAMB/UTME and other entrance examinations.
- Learners retaking an examination.
- Students who need targeted practice in specific subjects or topics.

**Parents and guardians**
- People paying for a student's subscription or exam package.
- Customers who value progress visibility, affordability, and trustworthy content.

**Schools and tutorial centres**
- Secondary schools, private lesson centres, and exam-preparation organisations.
- Teachers who assign practice, monitor completion, and identify weak topics.
- School administrators who need usage and progress reports.

**Institutional partners**
- Education-focused organisations, approved sponsors, publishers, content licensors, and other partners whose role and rights can be clearly documented.

### 2.2 Users, buyers, and decision-makers

The person using the product may not be the person paying. Design purchase flows to support student self-payment as well as parent/guardian payment. For institutional plans, distinguish the school buyer, administrator, teacher, and student permissions.

## 3. Core value proposition

ExamPilot should provide:

- Searchable examination questions organized by exam body, year, subject, and topic.
- Clear answer explanations and visible verification status.
- Timed mock exams and performance history.
- AI assistance for understanding MCQs, working through theory questions, and learning difficult topics.
- Image-based question submission where supported.
- Study recommendations based on practice performance.
- Mobile-friendly access and selected offline practice packs.
- School/teacher tools for assignments and progress review, introduced after individual learning flows are stable.

**Trust is part of the product:** source information, licensing, answer verification, and clear labels separating official/verified material from AI-generated learning assistance are essential differentiators.

## 4. Product packaging

**Confirmed initial access boundary:** Basic past-question practice remains free. Starting a timed mock exam requires an active plan entitlement with the key `mock_exams`. A learner who starts an exam while entitled can finish, submit, and review that attempt if the entitlement expires during the session. Exact free usage limits, detailed analytics access, and product prices remain undecided.

### 4.1 Free tier

Purpose: let learners experience real value, build trust, and discover the features they need.

Possible inclusions:
- Account and student profile.
- A daily or otherwise bounded set of practice questions.
- Basic MCQ feedback and explanations where available.
- Limited practice history and progress summary.
- Access to selected free question collections.
- A small introductory AI allowance only if its cost is controlled.

Rules:
- Free limits must be visible and understandable.
- Do not advertise a feature as free if it requires a payment step.
- Avoid using misleading timers or pressure tactics to force upgrades.
- Do not make basic account security, deletion, or privacy controls paid features.

### 4.2 Individual subscriptions

Purpose: offer predictable pricing for frequent learners.

Potential benefits:
- Higher or unlimited practice allowance, subject to fair-use protections.
- Full access to included question collections and practice modes.
- Timed mock exams and detailed performance analytics.
- Saved questions, revision lists, and study plans.
- Offline practice packs for content licensed for offline use.
- Discounts on selected AI credit packs, if unit economics support them.

“Unlimited” should not be promised if operational or licensing constraints require a fair-use cap. Prefer clear, measurable limits.

### 4.3 Exam and subject packages

Purpose: allow learners to pay for a specific goal rather than a broad subscription.

Examples:
- JAMB/UTME preparation package.
- WAEC subject bundle.
- NECO subject bundle.
- NABTEB preparation package.
- Topic-focused revision pack.
- A time-limited mock-exam bundle.

Each package must clearly list included subjects, years/content coverage, expiration rules, offline rights, and whether AI assistance is included or billed separately.

### 4.4 AI credits

AI requests can create variable third-party costs, so AI usage should be metered transparently.

Potential credit uses:
- Explain an MCQ.
- Solve or explain a theory question.
- Analyze an uploaded image.
- Generate practice questions.
- Provide topic tutoring or a revision summary.

Requirements:
- Publish the credit cost before the user confirms a request.
- Show remaining credits and transaction history.
- Reserve credits before processing and settle/refund safely according to the documented failure policy.
- Do not charge twice for retries or duplicate requests.
- Set per-user and platform-wide limits.
- Keep AI-generated output clearly labelled and do not imply that it is an official marking scheme unless verified.

AI credits should not be sold as a promise of correct answers. Provide a way to report incorrect or harmful output.

### 4.5 School and institutional plans

Potential features:
- Bulk student enrolment and class management.
- Teacher-created assignments from approved content.
- Due dates and completion status.
- Class-level performance reports.
- School-managed subscription or seat allocation.
- Content packs for the school's permitted use.
- Administrative controls and support.

Pricing options to validate:
- Per active student/seat per term.
- Annual school licence with a defined seat range.
- Tiered plans by enrolment and reporting needs.
- Paid onboarding or training for larger institutions, if justified.

Institutional pricing must account for support, onboarding, teacher training, data protection, and any additional licensing obligations. A school administrator should not automatically have access to every private student conversation or unrelated account data.

## 5. Illustrative pricing hypotheses

The following amounts are starting hypotheses from initial brainstorming, not confirmed final prices. Test willingness to pay, provider costs, content licensing costs, support burden, and competitor positioning before launch.

### 5.1 Individual subscriptions

| Plan | Illustrative price | Potential billing period | Positioning |
|---|---:|---|---|
| Free | ₦0 | Ongoing | Try the core learning experience |
| Weekly | ₦500 | 7 days | Short revision period |
| Monthly | ₦1,500 | 30 days | Regular preparation |
| Quarterly | ₦3,500 | 3 months | Sustained study |
| Annual | ₦10,000 | 12 months | Long-term value |

Do not assume the lowest price produces the best outcome. Evaluate payment-provider fees, taxes, refunds, customer support, licensing, AI usage, and affordability.

### 5.2 Illustrative AI credit packs

| Pack | Illustrative price | Intended use |
|---|---:|---|
| Starter | ₦300 for 20 credits | Occasional help |
| Standard | ₦1,000 for 100 credits | Regular study assistance |
| Intensive | ₦2,500 for 300 credits | Frequent AI use |

Before publishing these prices, define what one credit buys for each task type. Image-based requests and long theory responses may cost more to process than short explanations. Credit costs must be based on measured provider cost, not arbitrary labels.

### 5.3 School pricing

School pricing remains **to be validated**. Run interviews with schools and tutorial centres before fixing seat prices. Model a pilot offer with a defined number of learners, duration, teacher features, support level, and data-retention terms.

## 6. Revenue streams

Prioritize revenue streams in this order:

1. Individual subscriptions.
2. Exam/subject packages.
3. AI credit packs, with transparent metering.
4. School and tutorial-centre licences.
5. Approved sponsorships or educational partnerships.
6. Optional future offerings such as teacher-created revision packs, where rights and quality controls permit.

Avoid building the initial business around intrusive advertising, selling student data, or unverified “guaranteed success” claims.

## 7. Unit economics and cost control

Track contribution margin by product and customer segment.

### 7.1 Revenue and cost categories

**Revenue**
- Subscription payments.
- Exam/subject package sales.
- AI credit sales.
- Institutional licences and onboarding.
- Approved sponsorship revenue.

**Variable costs**
- Payment processing and transaction fees.
- AI text/image inference and related provider usage.
- Licensed content royalties or acquisition costs.
- Email/SMS verification.
- Storage, bandwidth, and file processing.
- Support and refunds where directly attributable.

**Fixed or semi-fixed costs**
- Hosting, database, queue workers, monitoring, and backups.
- Development and maintenance.
- Content review and editorial operations.
- Customer support and school onboarding.
- Legal, accounting, and compliance review.

### 7.2 Core formulas

- **Net collected revenue** = successful collected payments − refunds − chargebacks − applicable taxes/withholding where relevant.
- **Gross contribution** = net collected revenue − direct variable costs.
- **Subscription contribution per subscriber** = subscription net revenue − that subscriber's attributable variable costs.
- **AI contribution per request** = net revenue attributable to the request − provider cost − other variable request costs.
- **Customer acquisition cost (CAC)** = acquisition spend / number of new paying customers attributed to that spend.
- **Paid conversion rate** = paying active users / active eligible users, measured over a defined period.
- **Retention** = proportion of a cohort that remains active or paying at a later defined interval.

Use actual provider usage and payment reports. Do not estimate AI profitability only from credit sales because unused credits, refunds, retries, and different task costs affect margins.

### 7.3 AI financial safeguards

- Set a daily and monthly AI spend ceiling.
- Alert at configurable thresholds before the hard limit.
- Enforce per-user request, concurrency, and daily limits.
- Use task-specific credit costs informed by actual model usage.
- Prefer a lower-cost model for simple tasks when quality is acceptable.
- Keep a global kill switch and a controlled fallback mode.
- Reconcile provider invoices/usage against internal requests and credit ledger entries.
- Do not silently charge users for a failed request; follow the published failure policy.

## 8. Content acquisition and rights strategy

ExamPilot's catalogue is a core asset, but public availability does not automatically mean content is free to reproduce, distribute, sell, store offline, or submit to an AI provider.

Use a hybrid archive strategy:
- Content with explicit permission or suitable licences.
- Officially sourced material where the intended use is permitted.
- Original practice questions created by qualified contributors.
- User-submitted content only under clear submission terms and moderation.
- AI-generated practice questions that are clearly labelled and checked before being treated as reliable.

For each content collection, record source, rights holder, permission/license, allowed territories, display/download/offline rights, AI-processing rights, attribution requirements, expiration/renewal, and takedown contact/process.

Do not advertise “all questions from 1995 to date” unless coverage and rights have been verified. Publish a truthful coverage statement and mark missing years or subjects clearly.

## 9. Marketing and customer acquisition

### 9.1 Initial channels

- Educational content and search-friendly subject/topic pages.
- Student study tips and short worked examples on relevant social platforms.
- Partnerships with schools and tutorial centres.
- Teacher and student ambassadors with clear disclosure of incentives.
- Free practice sessions and limited mock-exam events.
- Referral codes with anti-fraud controls.
- Parent/guardian-facing information about value, safety, and progress visibility.

### 9.2 Acquisition principles

- Do not claim official endorsement without written authorization.
- Do not promise exam passes, guaranteed grades, or guaranteed admission.
- Do not use deceptive countdowns, fabricated scarcity, or hidden subscription renewals.
- Disclose paid promotions and referral rewards.
- Avoid exposing minors' scores, images, or testimonials without appropriate permission.
- Measure retention and learning engagement, not only sign-ups.

### 9.3 Early pilot

Run a limited pilot with a small, defined group of students and a few willing schools or tutors.

Measure:
- Successful registration and first-practice completion.
- Weekly active learners and repeat practice.
- Question reports and correction rate.
- Mock-exam completion.
- Free-to-paid conversion and refund rate.
- AI request success, cost, and user-reported helpfulness.
- Support volume and most common friction points.

Use these observations to refine the product and pricing before spending heavily on acquisition.

## 10. Trust, safety, and customer support

- Display source and verification status for content.
- Distinguish verified answers from AI-generated explanations.
- Provide a question/answer correction report.
- Publish pricing, renewal, cancellation, refund, and AI-credit policies in plain language.
- Offer account access, correction, and deletion processes consistent with legal obligations.
- Provide support escalation for payment discrepancies and unsafe AI responses.
- Avoid collecting unnecessary data about minors.
- Do not sell personal student data or use it for unrelated advertising.
- Give institutional customers clear terms about school access, teacher permissions, and student privacy.

## 11. Key product and business metrics

### Learning and product
- Registration completion.
- First question attempted.
- Questions attempted per active learner.
- Weekly/monthly active learners.
- Mock-exam start and completion rates.
- Repeat practice and revision-list usage.
- Question correction reports and resolution time.
- Learner feedback on explanations.

### Revenue
- Paying users by plan.
- Free-to-paid conversion.
- Average revenue per paying user.
- Renewal and churn rates.
- Revenue by subscription, package, AI credits, and institution.
- Refunds, failed payments, and chargebacks.
- Contribution margin by plan and AI task.

### AI operations
- Success and timeout rates.
- Average cost per task type.
- Credits reserved, charged, released, and refunded.
- Cost per active AI user.
- Reported error rate and correction rate.
- Spend-limit events and abuse blocks.

### Content operations
- Coverage by exam/body/year/subject.
- Percentage of published items with complete source and rights metadata.
- Percentage verified by a qualified reviewer.
- Duplicate and disputed-content rate.
- Average time from import to review.
- Takedown/correction resolution time.

Use cohort-based reporting and define every metric consistently. Avoid vanity metrics that do not inform product quality or sustainable revenue.

## 12. Refunds, cancellations, and financial operations

- Publish the cancellation and renewal rules before purchase.
- Show price, duration, included features, and AI-credit limits at checkout.
- Define how unused credits, expired subscriptions, failed renewals, refunds, and chargebacks are handled.
- Never represent pending payments as successful.
- Reconcile provider settlements and internal records on a scheduled basis.
- Restrict manual refunds and credit adjustments; require reasons and audit logs.
- Keep accounting records and invoices/receipts as required.
- Obtain professional advice on tax, consumer-protection, and payment obligations applicable to the business.

## 13. Risks and mitigations

| Risk | Mitigation |
|---|---|
| Students cannot afford subscriptions | Keep a useful free tier; test short-duration and subject-specific plans |
| AI provider costs exceed revenue | Credit reservations, task-based pricing, rate limits, spend ceilings, and model routing |
| Copyright or licensing dispute | Rights register, documented permissions, content review, takedown process |
| Wrong answers reduce trust | Verification labels, qualified review, correction workflow, feedback analytics |
| Seasonal revenue | Offer year-round revision tools, multiple exam categories, and school plans |
| Payment fraud or webhook replay | Server-side verification, signatures, idempotency, reconciliation |
| High churn | Measure learning engagement, improve usefulness, offer transparent renewal choices |
| School sales take longer than expected | Start with individual learners and small pilots; validate institutional demand |
| Platform outages or data loss | Tested backups, staged deployments, monitoring, and recovery plan |
| Misleading AI expectations | Clear AI labels, uncertainty, published limitations, and no pass guarantees |

## 14. Business experiments before scaling

Run controlled, low-cost experiments:
1. Test the free-to-paid feature boundary with real students.
2. Compare interest in subscriptions versus exam-specific packages.
3. Interview parents/guardians about payment preferences and trust concerns.
4. Interview teachers and school owners about reporting, assignments, and pricing.
5. Measure the real provider cost of MCQ explanations, theory answers, and image requests.
6. Test the proposed price hypotheses without misleading users or taking payment before the offer is ready.
7. Evaluate whether offline packs materially improve engagement and whether content rights permit them.
8. Compare acquisition channels based on retained active learners, not sign-up volume alone.

## 15. Decisions to finalize

- Exact free-tier limits.
- Which features are included in each subscription.
- Whether AI credits expire and under what transparent conditions.
- Credit cost by AI task and failure/refund policy.
- Final subscription and package prices after validation.
- School plan structure and pilot pricing.
- Content licensing and royalty budget.
- Refund, renewal, and cancellation policy.
- Initial acquisition budget and pilot cohort.
- Financial targets for gross contribution, churn, and support cost.

## 16. Business-model definition of done

The business model is ready for implementation when:
- Each revenue stream has a defined product, customer, and pricing rule.
- Pricing and entitlements are enforceable on the server.
- AI credits map to documented task costs and a published user policy.
- Payment, refund, cancellation, and reconciliation workflows are defined.
- Content rights and licensing costs are considered in product packaging.
- The free tier remains useful and pricing is presented honestly.
- Initial metrics, pilot plan, and unit-economics assumptions are documented.

**Recommendation:** launch with a trustworthy free practice experience, a small set of clear paid options, and carefully metered AI usage. Validate prices and unit economics with real learner behavior before expanding marketing spend or promising comprehensive historical coverage.
