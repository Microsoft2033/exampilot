# ExamPilot — Design System and UI/UX Specification

**Document status:** Initial product design specification  
**Product:** ExamPilot (working name; confirm trademark and domain availability before public launch)  
**Market:** Nigeria, with a mobile-first experience  
**Platforms:** Responsive web application and Progressive Web App (PWA)  
**Primary audiences:** Students, parents/guardians, teachers, school administrators, tutorial centres, and platform administrators

---

## 1. Product Vision

ExamPilot helps Nigerian learners prepare for examinations through a trusted past-question library, realistic practice tests, clear explanations, and an AI tutor that supports learning.

### Product promise

**Practise a question. Understand the answer. Know what to study next.**

The interface must make it easy to move from finding a question to practising it, reviewing the explanation, and improving weak topics. The product should feel academically trustworthy without feeling old-fashioned or intimidating.

### Core design principles

1. **Learning first:** Keep distractions away from questions, explanations, and exam sessions.
2. **Mobile first:** Design for narrow screens and intermittent connectivity before expanding to desktop layouts.
3. **Clear and calm:** Use consistent spacing, plain language, readable typography, and predictable interactions.
4. **Trustworthy content:** Show the source, year, subject, verification state, and answer status where relevant.
5. **Transparent AI:** Clearly distinguish verified answer keys, AI-generated explanations, model answers, and estimated scores.
6. **Accessible by default:** Support keyboard navigation, screen readers, contrast requirements, and reduced motion.
7. **Affordable and inclusive:** Avoid heavy pages, unnecessary animation, and data-intensive media.
8. **Progress without shame:** Present performance as guidance for improvement, not as a label of intelligence or ability.
9. **Privacy by design:** Do not expose student scores or personal information to other users without a legitimate, clearly explained permission.
10. **Consistent patterns:** Use shared components across student, teacher, school, and administrator experiences.

---

## 2. Brand Identity

### Brand personality

- Professional
- Encouraging
- Clear
- Reliable
- Modern
- Student-centred

### Working tagline

**Prepare smarter. Understand more. Perform with confidence.**

This is a proposed tagline and should be checked for brand conflicts before public use.

### Logo direction

Use a simple wordmark with a compact symbol that can work as an app icon. Possible visual concepts include a check mark integrated with a book, a page, or a simple forward-pointing shape. Avoid overly complex graduation-cap illustrations and avoid copying the identity of examination bodies.

The logo must remain legible at small sizes. Prepare:
- Full horizontal logo
- Compact symbol
- Light-background version
- Dark-background version
- Monochrome version
- PWA icon set

Do not use official WAEC, NECO, JAMB, or NABTEB logos as if ExamPilot were endorsed by those organisations. Any use of third-party marks requires appropriate permission and must not imply endorsement.

---

## 3. Colour System

Use a modern academic palette: navy and white as the foundation, with restrained blue accents and clear semantic colours.

| Token | Suggested value | Use |
|---|---|---|
| `brand-900` | `#102A43` | Primary headings, dark navigation, footer |
| `brand-800` | `#163A5F` | Hover states and strong brand surfaces |
| `brand-700` | `#1D4E89` | Primary actions and links |
| `brand-600` | `#2563A6` | Secondary brand accents |
| `brand-100` | `#EAF2FA` | Soft brand backgrounds |
| `surface` | `#FFFFFF` | Cards, dialogs, main content |
| `page` | `#F5F7FA` | Main page background |
| `text-primary` | `#172B4D` | Primary body text |
| `text-secondary` | `#526579` | Supporting text |
| `border` | `#D9E2EC` | Dividers, inputs, card outlines |
| `success` | `#16794B` | Correct answers and successful actions |
| `success-bg` | `#E8F6EE` | Success messages |
| `warning` | `#8A5700` | Cautions and attention states |
| `warning-bg` | `#FFF4D6` | Warning surfaces |
| `danger` | `#B42318` | Errors and destructive actions |
| `danger-bg` | `#FDECEA` | Error surfaces |
| `info` | `#175CD3` | Informational messages |
| `info-bg` | `#EFF6FF` | Informational surfaces |

### Colour rules

- Do not communicate correctness, errors, or status using colour alone. Add text, icons, or accessible labels.
- Check contrast for all text and interactive states against WCAG 2.2 AA targets.
- Do not use the primary navy background for every card; preserve visual hierarchy.
- Use semantic colours consistently across the application.
- Provide clear focus indicators for keyboard users.
- Avoid gradients as the default. Use them sparingly, if at all.

These values are initial design tokens and must be contrast-tested during implementation.

---

## 4. Typography

Use a highly legible sans-serif font. Prefer a performant system font stack initially; an approved web font may be added if it materially improves the experience.

### Type scale

| Token | Suggested size | Weight | Typical use |
|---|---:|---:|---|
| `display` | 36–44 px | 700 | Marketing hero on large screens |
| `h1` | 30–36 px | 700 | Page title |
| `h2` | 24–28 px | 700 | Major section heading |
| `h3` | 20–22 px | 600–700 | Card or subsection heading |
| `h4` | 18 px | 600 | Small section heading |
| `body-lg` | 18 px | 400 | Introductory text |
| `body` | 16 px | 400 | Standard content |
| `body-sm` | 14 px | 400 | Metadata and helper text |
| `caption` | 12–13 px | 400–500 | Secondary metadata only |

### Typography rules

- Body text should generally be at least 16 px.
- Use comfortable line height: approximately 1.5 for body text and 1.2–1.35 for headings.
- Do not use small caption text for essential instructions or question content.
- Support mathematical notation, chemical formulas, symbols, and superscripts.
- Use a maths-rendering library when needed; ensure rendered equations remain readable on small screens.
- Preserve line breaks and formatting in essay questions, passages, and model answers.
- Do not rely on all-caps text for emphasis.

---

## 5. Layout, Spacing, and Shape

### Layout grid

- Mobile: one-column layout with comfortable side padding.
- Tablet: one or two columns where content remains readable.
- Desktop: centred content with a maximum width suitable for the page type.
- Long reading and question content should use a narrower measure than dashboard grids.
- Exam mode should prioritise the question and answer controls over navigation chrome.

### Spacing scale

Use a consistent 4 px base scale: `4, 8, 12, 16, 20, 24, 32, 40, 48, 64`.

### Component shape

- Cards: 12–16 px radius.
- Inputs and buttons: 8–12 px radius.
- Pills and compact status tags: fully rounded where appropriate.
- Borders: subtle and consistent.
- Shadows: restrained; use borders and spacing before strong shadows.

### Responsive breakpoints

Use Tailwind CSS breakpoints as a starting point, but adapt to content rather than treating breakpoints as rigid device categories.

- Small mobile: below 640 px
- Large mobile / small tablet: 640–767 px
- Tablet / small desktop: 768–1023 px
- Desktop: 1024–1279 px
- Wide desktop: 1280 px and above

Test actual content at intermediate widths and with large text settings.

---

## 6. Navigation and Information Architecture

### Public website

Primary navigation:
- Home
- Past Questions
- AI Tutor
- How It Works
- Pricing
- For Schools
- Sign In
- Get Started

On small screens, use a compact header and accessible menu. Keep the primary call to action visible without covering content.

### Student application

Desktop sidebar:
- Dashboard
- Past Questions
- Practise by Topic
- Mock Examinations
- AI Tutor
- My Study Plan
- Bookmarks
- Results and Progress
- Downloads
- Subscription
- Settings
- Help

Mobile navigation:
- Home
- Practise
- AI Tutor
- Progress
- Profile

The mobile navigation should not obscure question controls, keyboard focus, dialogs, or the on-screen keyboard. Use contextual actions for less-frequent features.

### Teacher / school portal

- Overview
- Students
- Classes
- Assignments
- Tests and Exams
- Question Sets
- Reports
- School Subscription
- Settings

### Platform administration

- Overview
- Users
- Schools
- Examination Bodies
- Examinations and Sessions
- Subjects and Topics
- Question Bank
- Answer Keys and Explanations
- Content Rights and Sources
- AI Review Queue
- Plans and Entitlements
- Payments and Refunds
- AI Usage and Costs
- Reports and Audit Logs
- System Settings

Navigation items must be rendered according to permissions. Hiding a menu item is not a substitute for server-side authorisation.

---

## 7. Public Pages

### 7.1 Home page

Goals:
- Explain the product quickly.
- Help students start practising.
- Build trust with parents and schools.
- Present premium value without blocking free use.

Recommended sections:
1. Header and primary action
2. Hero headline and short description
3. Search or quick-select panel for exam, subject, and year
4. Supported examination categories
5. How it works: Practise, understand, improve
6. AI tutor capabilities
7. Mock examination and progress features
8. School and teacher offering
9. Pricing preview
10. Frequently asked questions
11. Footer with contact, privacy, terms, content notices, and support

Do not claim that the platform contains every paper from 1995 onward until the coverage has been verified. Show actual available coverage and avoid invented usage statistics, pass rates, testimonials, or institutional endorsements.

### 7.2 Past-question discovery

Provide a searchable, filterable interface with:
- Examination body
- Examination type
- Year/session
- Subject
- Paper or section
- Topic, where tagged
- Question type
- Availability of verified answers

Show the number of matching results and a clear empty state. Filters should be easy to use on mobile.

### 7.3 Pricing page

Clearly state:
- What is free
- What each paid plan unlocks
- AI usage limits and fair-use rules
- Billing period
- Renewal and cancellation terms
- Whether a plan includes question downloads
- Refund policy
- How to get help

Do not use deceptive countdown timers, preselected paid add-ons, or ambiguous recurring-payment language.

### 7.4 For schools page

Explain:
- Student and teacher management
- Assignments and tests
- Performance reports
- School-level licensing
- Onboarding and support
- Data privacy and access controls

Use a clear contact or demo request form with minimal required fields.

---

## 8. Authentication and Onboarding

### Registration

Keep initial registration simple:
- Name or preferred display name
- Email address or phone number, depending on the chosen authentication flow
- Password or approved passwordless flow
- Confirmation of applicable terms and privacy notice
- Age-appropriate privacy and consent flow where required

Collect additional information only when it is needed.

### Student onboarding

Ask for a small set of useful preferences:
1. Current education level or class
2. Target examination(s)
3. Subjects
4. Intended examination date, if known
5. Optional study goal

Allow students to skip non-essential steps and update preferences later.

### First-session experience

After onboarding, provide a clear next action:
- Start practising a subject
- Find a past question
- Ask the AI tutor
- Take a short diagnostic quiz

Avoid overwhelming new users with a long form or a large dashboard before they have completed their first learning task.

### Authentication states

Design for:
- Invalid credentials
- Forgotten password
- Expired verification link or code
- Rate-limited attempts
- Session expiry
- Account suspension
- Successful sign-in on a new device
- Network failure during authentication

Error messages should be helpful without revealing whether a particular email or phone number belongs to an account.

---

## 9. Student Dashboard

The dashboard should answer three questions:
1. What should I do next?
2. How am I progressing?
3. Where do I need more practice?

### Recommended layout

1. Welcome message and selected examination goal
2. Continue practising card
3. Quick actions: Past Questions, AI Tutor, Mock Exam
4. Study plan for today
5. Subject readiness cards based on actual practice performance
6. Recent activity
7. Topics needing attention
8. Upcoming personal study goals or reminders
9. Download/synchronisation status when relevant

### Readiness indicators

Readiness percentages must be calculated from defined, sufficient practice data. If the student has not answered enough questions, show “Not enough data yet” rather than a misleading percentage.

Explain that readiness is an estimate based on activity within ExamPilot and is not a prediction or guarantee of an official examination grade.

### Dashboard states

- New user with no activity
- Returning learner
- Incomplete onboarding
- No internet connection
- Subscription expired
- No available content for selected filters
- Data loading or temporary service failure

---

## 10. Past-Question Experience

### Question card

Each question card may include:
- Question text or image
- Question number
- Examination body and type
- Year/session and paper
- Subject and topic, if known
- Marks, if known
- Question type
- Source/rights metadata where appropriate
- Answer-verification label where appropriate

Do not present uncertain metadata as fact. Distinguish official source information from platform-added tags.

### Objective questions

- Display answer options with large, touch-friendly targets.
- Permit keyboard navigation.
- Avoid marking an answer as correct or incorrect before submission unless the selected practice mode explicitly provides immediate feedback.
- Preserve selected answers when moving between questions.
- Clearly show unanswered questions.
- Allow review and change of answers before final submission when the mode supports it.

### Explanations

After the relevant answer reveal or submission, show:
- Correct answer
- Explanation
- Optional step-by-step solution
- Topic reference
- “Ask AI to explain” action
- Report an issue action

Clearly label the source and status of the answer key. Do not label an AI-generated explanation as an official marking scheme.

### Theory questions

Display:
- Full prompt
- Available marks, if verified
- Instructions and word/format guidance when provided by the source
- Answer editor or response field
- Save draft state
- Submit for feedback action
- Rubric or marking-guide status

A generated answer should be labelled “AI model answer” or similar. An AI-estimated score must never be represented as an official examination score.

---

## 11. Examination Simulator

The simulator should support realistic practice while avoiding unnecessary stress or visual clutter.

### Pre-exam setup

Show:
- Examination type
- Subject
- Paper/session where applicable
- Number of questions
- Duration
- Marking and navigation rules
- Whether answers are revealed immediately or only after submission

### Exam screen

Desktop:
- Main question area
- Answer controls
- Question navigator
- Timer and progress
- Previous/next controls
- Review flag
- Submit action

Mobile:
- Single-column question area
- Compact timer and progress
- Large answer targets
- Accessible previous/next controls
- Collapsible question navigator
- Persistent, non-obstructive submission action

### Important behaviours

- Autosave responses locally where supported and securely synchronise when online.
- Clearly show whether answers are saved locally, synchronised, or not yet saved.
- Warn before leaving an active test if unsaved work may be lost.
- Confirm before final submission.
- Handle expired timers consistently on server and client.
- Prevent duplicate submissions and duplicate result records.
- Do not let a client-side timer be the sole authority for exam timing.
- Provide an accessible review of unanswered and flagged questions.
- Explain the marking rules before the exam starts.

### Results screen

Show:
- Score and total possible marks
- Correct, incorrect, and unanswered counts where applicable
- Time used
- Topic-level performance when enough data exists
- Explanation review
- Recommended next steps
- Retake action where allowed

Do not make unsupported predictions about official grades.

---

## 12. AI Tutor and Question Solver

ExamPilot has two complementary AI experiences.

### 12.1 Conversational AI tutor

Purpose:
- Explain topics
- Answer follow-up questions
- Give hints
- Generate practice questions
- Help students understand why an answer is correct

Interface:
- Conversation history
- Clear new-chat action
- Message composer
- Image attachment action
- Send button
- Loading and cancellation states where supported
- Feedback/report response action
- Usage indicator when applicable

Show an educational-use notice that AI responses can be wrong and should be checked against verified materials where relevant.

### 12.2 Dedicated question-solving workspace

Workflow:
1. Type or paste a question, or upload an image.
2. Preview and crop/replace the image if supported.
3. Select a preferred response mode:
   - Solve step by step
   - Explain a provided answer
   - Give a hint
   - Generate similar practice
4. Submit the request.
5. Display the result with readable steps and a clearly identified final answer.
6. Allow a follow-up question or report.

### AI response design

Where relevant, structure responses as:
- Question understood
- Concepts or formula used
- Step-by-step reasoning suitable for the learner
- Final answer
- Check or verification
- Related practice

For essay and theory questions, distinguish:
- Verified official answer or marking guide, if lawfully available and confirmed
- AI-generated model answer
- AI-estimated rubric score
- Human-reviewed feedback

### Image upload states

Design for:
- Uploading
- File too large
- Unsupported format
- Unreadable image
- Multiple questions detected
- Diagram unclear
- Network failure
- AI service unavailable
- Usage limit reached
- Successful solution

Validate file types and sizes on both client and server. Do not rely on a filename extension alone. Keep uploaded images private by default and apply a retention policy.

### AI trust and safety

- Never fabricate a source or claim a generated answer is official.
- Show uncertainty when the image or question is ambiguous.
- Let users report incorrect or unsafe responses.
- Avoid exposing private prompts, API keys, or internal system instructions.
- Apply server-side usage limits, abuse prevention, and cost monitoring.
- Use appropriate safeguards for minors and sensitive data.
- Do not promise “unlimited AI” unless the plan's limits and cost model genuinely support the claim.

---

## 13. Study Plan and Personalised Learning

### Study plan view

Provide:
- Daily tasks
- Subject/topic
- Estimated time
- Status: not started, in progress, completed
- Reason for recommendation
- Reschedule or mark complete actions

### Recommendation principles

Recommendations should be explainable and based on observed practice performance, selected goals, and time remaining before the student's intended examination.

Avoid:
- Treating limited data as certainty
- Shaming students for missed tasks
- Creating unrealistic daily workloads
- Suggesting that a readiness score guarantees success

Allow students to adjust available study time and subject priorities.

### Mistake review

Provide a collection of previously missed or flagged questions, with:
- Original question
- Student's previous response, where available
- Correct answer and explanation
- Topic
- Date last practised
- Retry action

---

## 14. Offline Practice and PWA

The initial offline experience should focus on selected, downloadable question sets and practice sessions. AI solving and live account actions require a connection.

### Offline-capable actions

Where technically supported:
- Open previously downloaded question sets
- Complete offline practice sessions
- Save answers locally
- View cached explanations that are part of the downloaded set
- Review the local session summary

### Online-required actions

- AI tutor requests
- New downloads
- Payments and subscription changes
- Account and password changes
- Live school reports
- Server-confirmed entitlement changes

### Download management

Provide:
- Available download size
- Download progress
- Pause/retry where supported
- Last updated date
- Remove download action
- Storage usage guidance

### Synchronisation

Show an explicit state:
- Saved on this device
- Waiting to sync
- Syncing
- Synced
- Sync failed — retry

Use stable session IDs and idempotent server operations to prevent duplicate results. Resolve conflicting edits predictably and never silently discard a student's answers.

### Offline limitations and privacy

- Explain that downloaded content may become outdated and should be refreshed periodically.
- Enforce content rights for offline use.
- Do not store sensitive account secrets in local storage.
- Use appropriate browser storage and service-worker caching strategies.
- Provide a way to clear locally stored data from the device.
- Treat shared-device privacy as an important use case.

---

## 15. Subscription and Payments UI

### Plan comparison

Present a simple comparison of Free, Premium, and School plans. Explain the value of each plan in plain language.

### Checkout

Show:
- Selected plan
- Price and billing period
- Applicable taxes or fees, if any
- Renewal terms
- Payment provider
- Secure checkout action
- Help and cancellation information

Do not collect or store raw card details in the ExamPilot application. Use the payment provider's approved checkout flow.

### Payment states

Design for:
- Payment pending
- Payment successful
- Payment failed
- Payment cancelled
- Verification pending
- Duplicate callback
- Refund pending
- Refunded
- Subscription active
- Subscription expired
- Subscription renewal failed

Access to paid features must be based on verified server-side payment and entitlement state, not merely on a browser redirect.

### AI credits

Display:
- Available balance
- What consumes credits
- Estimated cost or credit use before expensive actions, where feasible
- Transaction history
- Failed-request handling
- Purchase action

Do not deduct credits twice for retries or failed operations. The backend must be authoritative for balances.

---

## 16. Teacher and School Experience

### School dashboard

Show:
- Student enrolment
- Class activity
- Assignments awaiting review
- Recent assessment results
- Subject-level trends
- Subscription status

### Teacher workflow

A teacher should be able to:
1. Create or select a class.
2. Select a question set or create an authorised assessment.
3. Assign it to students.
4. Set a deadline and attempt rules.
5. Monitor completion.
6. Review results and AI-assisted feedback.
7. Provide additional learning activities.

### Student privacy

- Teachers should only access students and classes they are authorised to manage.
- School administrators should only access data within their institution and permitted scope.
- Students should see what information is shared with teachers or schools.
- Avoid public leaderboards that expose individual performance without a clear, appropriate basis.
- Use aggregate reports where individual detail is unnecessary.

---

## 17. Admin Content Management and Quality Assurance

The admin interface is an operational tool and should prioritise clarity, accuracy, and traceability over decoration.

### Question review interface

Support:
- Original source or reference
- Source and licence metadata
- Examination and subject metadata
- Question text and images
- Answer options
- Proposed answer
- Explanation
- AI draft versus human-reviewed status
- Review history
- Approve, reject, edit, or flag actions

### Content states

Use a controlled workflow such as:
- Imported
- Needs metadata
- Awaiting answer
- AI draft
- Under human review
- Verified
- Published
- Flagged
- Archived

Only appropriately authorised reviewers may publish verified content. Every material change to a published answer should be auditable.

### Rights management

Store, where applicable:
- Rights holder
- Source
- Licence or permission reference
- Permitted commercial use
- Permitted offline use
- Attribution requirements
- Expiry or review date
- Takedown status

Do not publish a question merely because it was found online or supplied by a user.

---

## 18. Reusable UI Components

Build reusable Blade components and, where useful, Alpine.js interactions for:

- Buttons: primary, secondary, outline, danger, text
- Form inputs and validation messages
- Selects and searchable filters
- Cards and statistic cards
- Status badges
- Tabs
- Breadcrumbs
- Pagination
- Search field
- Question card
- Answer option
- Explanation panel
- Timer
- Question navigator
- Progress indicator
- Empty state
- Loading skeleton
- Toast notification
- Confirmation dialog
- File uploader
- Offline/sync indicator
- Subscription plan card
- AI chat message
- AI response feedback controls
- Accessible dropdown and mobile navigation

Each component must have documented states: default, hover, focus, active, disabled, loading, success, and error where relevant.

---

## 19. Loading, Empty, Error, and Success States

Every major feature must handle more than the ideal success path.

### Loading
Use restrained skeletons or progress indicators. Avoid large blocking spinners for ordinary navigation.

### Empty states
Explain why no content appears and provide a useful next action, such as clearing filters or selecting another subject.

### Errors
Use plain language, explain whether the action was saved, and offer retry where safe. Do not expose stack traces, SQL errors, API keys, or internal server details.

### Success
Confirm the completed action and explain what happens next.

### Network failures
Preserve unsent work where safe, show the connection state, and avoid claiming that a response or payment was saved until the server confirms it.

### Destructive actions
Use confirmation for deletion, removing downloads, ending a test, or other actions that may lose work. Provide undo where feasible.

---

## 20. Accessibility Requirements

Target **WCAG 2.2 AA** as the accessibility baseline.

Requirements include:
- Full keyboard operation
- Visible focus indicators
- Semantic headings and landmarks
- Proper labels for form controls
- Screen-reader announcements for dynamic feedback
- Sufficient text and interface contrast
- Large touch targets, aiming for at least 44 × 44 CSS pixels for primary touch controls where practical
- No colour-only meaning
- Respect for reduced-motion preferences
- Zoom and reflow support
- Accessible validation and error messages
- Captions or transcripts for meaningful audio/video
- Mathematical and scientific content that is as accessible as practicable

Test with keyboard-only navigation, screen readers, zoom, and real mobile devices.

---

## 21. Performance and Low-Data Design

The platform must work well on common phones and variable Nigerian network conditions.

- Keep initial pages lightweight.
- Compress and appropriately size images.
- Lazy-load non-critical media.
- Avoid autoplay video.
- Paginate large question lists.
- Cache only appropriate public or authorised resources.
- Keep JavaScript focused and avoid unnecessary frontend dependencies.
- Provide meaningful loading states.
- Make offline downloads explicit and user-controlled.
- Monitor page performance on real mobile connections.
- Do not cache sensitive pages in shared caches.
- Use server-side checks for access-controlled content even when UI elements are cached.

Performance targets should be defined and measured during implementation using real-device testing rather than assumed from local development.

---

## 22. Privacy, Security, and Trust

This design document defines UI expectations, not the full security architecture. Detailed controls belong in `security.md` and `architecture.md`.

The interface must support:
- Clear privacy notice and terms
- Appropriate age and guardian-consent flows where required
- Account and session management
- Secure password reset
- Clear subscription and cancellation information
- Minimal data collection
- Appropriate access controls for school data
- Private-by-default uploads
- User reporting for incorrect content
- Support and complaint channels
- Clear account deletion or data-request pathways where applicable

Never show passwords in plain text. Never display private student data in public rankings by default. Do not expose internal identifiers unnecessarily.

---

## 23. Analytics and Product Measurement

Use privacy-conscious analytics to understand whether students are learning and whether the business is sustainable.

Potential events:
- Registration completed
- Onboarding completed
- First question attempted
- Practice session completed
- Explanation opened
- AI request completed or failed
- Image question submitted
- Study task completed
- Mock exam completed
- Plan viewed
- Checkout started
- Payment confirmed
- Subscription cancelled
- Download completed
- Offline session synchronised

Avoid collecting the full text of student questions or AI conversations in analytics events unless there is a clearly justified, disclosed, protected operational need. Prefer event metadata and aggregated metrics.

Core product metrics:
- Activation: users who complete a meaningful first learning activity
- Weekly and monthly active learners
- Practice sessions completed
- Return rate
- AI success and error rates
- Cost per AI task
- Free-to-paid conversion
- Subscription renewal and cancellation
- School activation and retention
- Content error reports and resolution time

Do not optimise solely for time spent in the application. Prioritise meaningful learning outcomes and student trust.

---

## 24. Suggested Page Inventory

### Public
- Home
- About
- How It Works
- Past Questions Search
- Pricing
- For Schools
- FAQ
- Contact and Support
- Privacy Policy
- Terms of Service
- Content and AI Disclaimer

### Authentication
- Register
- Sign In
- Verify Account
- Forgot Password
- Reset Password

### Student
- Dashboard
- Exam and Subject Selector
- Question Library
- Topic Practice
- Question Details
- Practice Session
- Exam Instructions
- Active Mock Exam
- Results
- Answer Review
- AI Tutor
- Question Solver
- Study Plan
- Mistake Review
- Bookmarks
- Downloads and Sync
- Subscription and AI Credits
- Profile and Settings
- Help and Feedback

### Teacher / School
- School Overview
- Classes
- Student Roster
- Assignments
- Assessment Builder
- Results and Reports
- Subscription
- School Settings

### Administration
- Admin Overview
- Users and Roles
- Schools
- Examination Configuration
- Subjects and Topics
- Question Import
- Question Review
- Answer and Explanation Review
- Content Rights
- AI Review Queue
- Plans and Entitlements
- Payments and Refunds
- AI Usage and Cost Reports
- Audit Logs
- System Configuration

---

## 25. Acceptance Criteria for the Design

The design is ready for implementation when:

1. Every key audience has a clear navigation structure.
2. The student can find a past question in a few understandable steps.
3. Objective and theory questions are readable and usable on narrow mobile screens.
4. The AI tutor and dedicated solver are clearly distinguishable but connected.
5. Official, verified, AI-generated, and estimated information are visually differentiated.
6. Exam mode makes time, progress, answers, and submission state clear.
7. Offline downloads and synchronisation states are understandable.
8. Pricing, renewal, cancellation, and AI limits are transparent.
9. School data is presented according to user permissions.
10. Loading, empty, error, and success states are specified for critical workflows.
11. Accessibility checks are part of component and page testing.
12. The design avoids unsupported claims about question coverage, examination results, or official endorsement.
13. The interface is usable on low-to-mid-range Android devices and variable network connections.
14. Shared components and design tokens are documented for consistent implementation.

---

## 26. Decisions Still Open

The following should be confirmed during product and architecture planning rather than guessed in the UI:

- Final brand name, logo, and trademark/domain clearance
- Exact plan prices and AI usage limits
- Initial examination and subject launch list
- Content sources, rights, and historical coverage
- Authentication method and account verification
- AI provider and model routing
- Exact offline storage and synchronisation strategy
- School billing and permissions
- Data retention and privacy requirements
- Hosting and operational monitoring

---

## 27. Implementation Notes

Recommended implementation order:

1. Establish Tailwind design tokens and base layout.
2. Build reusable navigation, forms, cards, badges, alerts, and dialogs.
3. Implement public pages and authentication screens.
4. Build the student shell and dashboard states.
5. Implement question discovery and practice screens.
6. Build the examination simulator.
7. Add the AI tutor and dedicated question solver.
8. Add subscription, payment, and entitlement screens.
9. Implement offline downloads and synchronisation indicators.
10. Build teacher/school and admin interfaces.
11. Perform accessibility, responsive, performance, security, and usability testing.

**Source of truth:** This document defines the initial design direction. Any change to a core decision should be recorded here and reflected in the architecture, implementation plan, and acceptance tests.
