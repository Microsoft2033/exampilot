<?php

use App\Http\Controllers\ExamCatalogueController;
use App\Http\Controllers\ExternalQuestionSearchController;
use App\Http\Controllers\ExternalQuestionPracticeController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AiTutorController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\CourseStudyPlannerController;
use App\Http\Controllers\StudyGuideController;
use App\Http\Controllers\Admin\ContentSourceController;
use App\Http\Controllers\Admin\BillingCatalogController;
use App\Http\Controllers\Admin\PlanGrantController;
use App\Http\Controllers\Admin\QuestionController as AdminQuestionController;
use App\Http\Controllers\Admin\QuestionReportController as AdminQuestionReportController;
use App\Http\Controllers\Admin\QuestionQualityController;
use App\Http\Controllers\Admin\AiUsageController;
use App\Http\Controllers\Admin\AiCreditAdjustmentController;
use App\Http\Controllers\Admin\AlertsController;
use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminMfaController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\QuestionBulkController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\TopicController;
use App\Http\Controllers\Admin\StaffAccessController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\MockExamController;
use App\Http\Controllers\OfflinePracticeController;
use App\Http\Controllers\PracticeController;
use App\Http\Controllers\QuestionReportController;
use App\Http\Controllers\SocialAuthController;
use App\Http\Controllers\StudentWorkspaceController;
use App\Http\Controllers\StudentQuizController;
use App\Http\Controllers\SyllabusController;
use App\Http\Middleware\EnsureActiveAccount;
use App\Models\User;
use App\Support\AccountActivity;
use Illuminate\Support\Facades\Route;

Route::get('/', LandingController::class)->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.store');
    Route::get('/register', [AuthController::class, 'showRegistration'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:registration')->name('register.store');
    Route::get('/auth/{provider}/redirect', [SocialAuthController::class, 'redirect'])
        ->whereIn('provider', ['google', 'apple'])->middleware('throttle:6,1')->name('oauth.redirect');
    Route::get('/auth/google/callback', [SocialAuthController::class, 'googleCallback'])
        ->middleware('throttle:10,1')->name('oauth.google.callback');
    Route::post('/auth/apple/callback', [SocialAuthController::class, 'appleCallback'])
        ->middleware('throttle:10,1')->name('oauth.apple.callback');
    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->middleware('throttle:password-reset')->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:password-reset')->name('password.update');
});

Route::get('/admin/login', [AdminAuthController::class, 'showLogin'])->middleware('throttle:login')->name('admin.login');
Route::post('/admin/login', [AdminAuthController::class, 'login'])->middleware('throttle:login')->name('admin.login.store');
Route::get('/admin/mfa', [AdminMfaController::class, 'challenge'])->middleware('throttle:admin-mfa')->name('admin.mfa.challenge');
Route::post('/admin/mfa', [AdminMfaController::class, 'completeChallenge'])->middleware('throttle:admin-mfa')->name('admin.mfa.complete');
Route::middleware(['auth', EnsureActiveAccount::class])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/email/verify', [AuthController::class, 'verificationNotice'])->name('verification.notice');
    Route::post('/email/verify', [AuthController::class, 'verifyEmailCode'])
        ->middleware('throttle:6,1')->name('verification.verify');
    Route::post('/email/verification-notification', [AuthController::class, 'resendVerification'])
        ->middleware('throttle:6,1')->name('verification.send');

    Route::middleware(['verified', 'can:student.access'])->group(function (): void {
        Route::get('/dashboard', [StudentWorkspaceController::class, 'index'])->name('dashboard');
        Route::get('/offline/csrf-token', [OfflinePracticeController::class, 'csrfToken'])->name('offline.csrf-token');
        Route::get('/offline/practice-sessions/{session}/pack', [OfflinePracticeController::class, 'download'])->middleware('throttle:30,1')->name('offline.practice.pack');
        Route::post('/offline/practice-sessions/{session}/sync', [OfflinePracticeController::class, 'sync'])->middleware('throttle:practice-submit')->name('offline.practice.sync');
        Route::get('/quizzes', [StudentQuizController::class, 'index'])->name('quizzes.index');
        Route::post('/quizzes', [StudentQuizController::class, 'store'])->middleware('throttle:ai-tutor')->name('quizzes.store');
        Route::get('/quizzes/invitations', [StudentQuizController::class, 'invitations'])->name('quizzes.invitations');
        Route::post('/quizzes/presence', [StudentQuizController::class, 'presence'])->middleware('throttle:120,1')->name('quizzes.presence');
        Route::post('/quizzes/{quiz}/respond', [StudentQuizController::class, 'respond'])->middleware('throttle:quiz-actions')->name('quizzes.respond');
        Route::post('/quizzes/{quiz}/start', [StudentQuizController::class, 'start'])->middleware('throttle:quiz-actions')->name('quizzes.start');
        Route::post('/quizzes/{quiz}/submit', [StudentQuizController::class, 'submit'])->middleware('throttle:quiz-actions')->name('quizzes.submit');
        Route::post('/quizzes/{quiz}/end', [StudentQuizController::class, 'end'])->middleware('throttle:quiz-actions')->name('quizzes.end');
        Route::get('/quizzes/{quiz}', [StudentQuizController::class, 'show'])->name('quizzes.show');
        Route::get('/study-planner', [CourseStudyPlannerController::class, 'index'])->name('study-planner.index');
        Route::post('/study-planner', [CourseStudyPlannerController::class, 'recommend'])->middleware('throttle:ai-tutor')->name('study-planner.recommend');
        Route::get('/study-guides', [StudyGuideController::class, 'index'])->name('study-guides.index');
        Route::post('/study-guides', [StudyGuideController::class, 'generate'])->middleware('throttle:ai-tutor')->name('study-guides.generate');
        Route::get('/ai-tutor', [AiTutorController::class, 'index'])->name('ai-tutor.index');
        Route::post('/ai-tutor/topic', [AiTutorController::class, 'teach'])->middleware('throttle:ai-tutor')->name('ai-tutor.topic');
        Route::post('/ai-tutor/question', [AiTutorController::class, 'solveQuestion'])->middleware('throttle:ai-tutor')->name('ai-tutor.question');
        Route::post('/ai-tutor/hint', [AiTutorController::class, 'hint'])->middleware('throttle:ai-tutor')->name('ai-tutor.hint');
        Route::post('/ai-tutor/theory-feedback', [AiTutorController::class, 'evaluateTheory'])->middleware('throttle:ai-tutor')->name('ai-tutor.theory.evaluate');
        Route::post('/ai-tutor/questions/{question}/explain', [AiTutorController::class, 'explainPracticeQuestion'])->middleware('throttle:ai-tutor')->name('ai-tutor.question.explain');
        Route::post('/ai-tutor/practice/generate', [AiTutorController::class, 'generatePractice'])->middleware('throttle:ai-tutor')->name('ai-tutor.practice.generate');
        Route::get('/ai-tutor/practice/{practiceSet}', [AiTutorController::class, 'showGeneratedPractice'])->name('ai-tutor.practice.show');
        Route::post('/ai-tutor/practice/{practiceSet}/submit', [AiTutorController::class, 'submitGeneratedPractice'])->middleware('throttle:practice-submit')->name('ai-tutor.practice.submit');
        Route::post('/ai-tutor/question/image', [AiTutorController::class, 'previewQuestionImage'])->middleware('throttle:ai-tutor')->name('ai-tutor.question.image');
        Route::get('/ai-tutor/question/image/{publicId}', [AiTutorController::class, 'questionImageStatus'])->name('ai-tutor.question.image.status');
        Route::get('/ai-tutor/conversations/{conversation}', [AiTutorController::class, 'show'])->name('ai-tutor.conversations.show');
        Route::delete('/ai-tutor/conversations/{conversation}', [AiTutorController::class, 'destroyConversation'])->middleware('throttle:conversation-delete')->name('ai-tutor.conversations.destroy');
        Route::post('/ai-tutor/conversations/{conversation}/messages', [AiTutorController::class, 'reply'])->middleware('throttle:ai-tutor')->name('ai-tutor.conversations.reply');
        Route::post('/ai-tutor/feedback', [AiTutorController::class, 'feedback'])->middleware('throttle:ai-tutor')->name('ai-tutor.feedback');
        Route::get('/workspace/{section}', [StudentWorkspaceController::class, 'section'])
            ->whereIn('section', ['mock-exams', 'ai-tutor', 'study-resources', 'progress', 'subscriptions'])
            ->name('workspace.section');
        Route::get('/profile', [AuthController::class, 'profile'])->name('profile.edit');
        Route::put('/profile', [AuthController::class, 'updateProfile'])->name('profile.update');
        Route::get('/practice', ExternalQuestionSearchController::class)->middleware('throttle:30,1')->name('practice.index');
        Route::get('/syllabus', [SyllabusController::class, 'index'])->middleware('throttle:30,1')->name('syllabus.index');
        Route::post('/practice/attempts', [ExternalQuestionPracticeController::class, 'start'])->middleware('throttle:practice-start')->name('practice.attempts.start');
        Route::get('/practice/attempts/{attempt}', [ExternalQuestionPracticeController::class, 'show'])->name('practice.attempts.show');
        Route::post('/practice/attempts/{attempt}/submit', [ExternalQuestionPracticeController::class, 'submit'])->middleware('throttle:practice-submit')->name('practice.attempts.submit');
        Route::get('/practice/history', [PracticeController::class, 'history'])->name('practice.history');
        Route::post('/practice/sessions', [PracticeController::class, 'start'])->middleware('throttle:practice-start')->name('practice.sessions.start');
        Route::get('/practice/sessions/{session}', [PracticeController::class, 'show'])->name('practice.sessions.show');
        Route::post('/practice/sessions/{session}/submit', [PracticeController::class, 'submit'])->middleware('throttle:practice-submit')->name('practice.sessions.submit');
        Route::post('/practice/sessions/{session}/questions/{sessionQuestion}/answer-image', [PracticeController::class, 'readTheoryAnswerImage'])->middleware('throttle:ai-tutor')->name('practice.sessions.answer-image');
        Route::post('/practice/sessions/{session}/questions/{question}/report', [QuestionReportController::class, 'store'])->middleware('throttle:question-report')->name('practice.questions.report');
        Route::get('/mock-exams', [MockExamController::class, 'index'])->name('mock-exams.index');
        Route::post('/mock-exams/attempts', [MockExamController::class, 'start'])->middleware('throttle:practice-start')->name('mock-exams.attempts.start');
        Route::get('/mock-exams/attempts/{attempt}', [MockExamController::class, 'show'])->name('mock-exams.attempts.show');
        Route::post('/mock-exams/attempts/{attempt}/questions/{question}/answer', [MockExamController::class, 'answer'])->whereNumber('question')->middleware('throttle:practice-submit')->name('mock-exams.attempts.answer');
        Route::post('/mock-exams/attempts/{attempt}/submit', [MockExamController::class, 'submit'])->middleware('throttle:practice-submit')->name('mock-exams.attempts.submit');
        Route::get('/saved-papers', [\App\Http\Controllers\LocalMockExamController::class, 'history'])->name('local-mock-exams.history');
        Route::post('/saved-papers/blueprints/{blueprint}/start', [\App\Http\Controllers\LocalMockExamController::class, 'startFromBlueprint'])->middleware('throttle:practice-start')->name('local-mock-exams.start');
        Route::get('/saved-papers/{attempt}', [\App\Http\Controllers\LocalMockExamController::class, 'show'])->name('local-mock-exams.show');
        Route::post('/saved-papers/{attempt}/questions/{question}/answer', [\App\Http\Controllers\LocalMockExamController::class, 'answer'])->whereNumber('question')->middleware('throttle:practice-submit')->name('local-mock-exams.answer');
        Route::post('/saved-papers/{attempt}/submit', [\App\Http\Controllers\LocalMockExamController::class, 'submit'])->middleware('throttle:practice-submit')->name('local-mock-exams.submit');
        Route::get('/subscriptions', [BillingController::class, 'index'])->name('billing.entitlements');
        Route::post('/billing/checkout', [BillingController::class, 'checkout'])->middleware('throttle:billing-checkout')->name('billing.checkout');
        Route::get('/billing/paystack/callback', [BillingController::class, 'callback'])->middleware('throttle:billing-checkout')->name('billing.paystack.callback');
        Route::post('/billing/payments/{payment}/verify', [BillingController::class, 'verifyPayment'])->middleware('throttle:billing-checkout')->name('billing.payments.verify');
        Route::get('/subscriptions/payments/{payment}/receipt', [BillingController::class, 'receipt'])->name('billing.payments.receipt');

    });
});

Route::middleware(['auth:admin', \App\Http\Middleware\AuthenticateAdminSession::class, EnsureActiveAccount::class, 'can:admin.access'])->prefix('admin')->group(function (): void {
        Route::post('/logout', [AdminAuthController::class, 'logout'])->name('admin.logout');
        Route::get('/dashboard', AdminDashboardController::class)->name('admin.dashboard');
        Route::get('/security/step-up', [AdminMfaController::class, 'stepUp'])->name('admin.security.step-up');
        Route::post('/security/step-up', [AdminMfaController::class, 'verifyStepUp'])
            ->middleware('throttle:admin-mfa')->name('admin.security.step-up.verify');
        Route::get('/security', [AdminMfaController::class, 'security'])->name('admin.security');
        Route::post('/security/recovery-codes', [AdminMfaController::class, 'regenerateRecoveryCodes'])
            ->middleware('throttle:admin-mfa')->name('admin.security.recovery-codes.regenerate');
        Route::get('/security/recovery-codes', [AdminMfaController::class, 'showRecoveryCodes'])->name('admin.security.recovery-codes');
        Route::post('/security/recovery-codes/acknowledge', [AdminMfaController::class, 'acknowledgeRecoveryCodes'])->name('admin.security.recovery-codes.acknowledge');
        Route::prefix('staff')->name('admin.staff.')->middleware('can:staff.access')->group(function (): void {
            Route::get('/', [StaffAccessController::class, 'index'])->name('index');
            Route::post('/{user}/access', [StaffAccessController::class, 'update'])
                ->middleware(['can:staff.manage', \App\Http\Middleware\RequireRecentAdminMfa::class])->name('access.update');
        });
        Route::prefix('alerts')->name('admin.alerts.')->middleware('can:platform.alerts.view')->group(function (): void {
            Route::get('/', AlertsController::class)->name('index');
            Route::get('/payment-webhooks', [AlertsController::class, 'webhooks'])->name('webhooks');
        });
        Route::prefix('audit-logs')->name('admin.audit-logs.')->middleware('can:audit.logs.view')->group(function (): void {
            Route::get('/', [AuditLogController::class, 'index'])->name('index');
            Route::post('/export', [AuditLogController::class, 'export'])
                ->middleware(['throttle:5,1', \App\Http\Middleware\RequireRecentAdminMfa::class])->name('export');
        });

        Route::prefix('billing')->name('admin.billing.')->middleware('can:billing.catalog.manage')->group(function (): void {
            Route::get('/catalog', [BillingCatalogController::class, 'index'])->name('catalog');
            Route::get('/grants', [PlanGrantController::class, 'index'])->name('grants');
            Route::post('/grants', [PlanGrantController::class, 'store'])->middleware('throttle:10,1')->name('grants.store');
            Route::post('/products', [BillingCatalogController::class, 'store'])->name('products.store');
            Route::put('/products/{product}', [BillingCatalogController::class, 'update'])->name('products.update');
            Route::post('/products/{product}/entitlements', [BillingCatalogController::class, 'storeEntitlement'])->name('products.entitlements.store');
            Route::post('/products/{product}/prices', [BillingCatalogController::class, 'storePrice'])->name('products.prices.store');
            Route::put('/products/{product}/prices/{price}', [BillingCatalogController::class, 'updatePrice'])->name('products.prices.update');
            Route::post('/products/{product}/publish', [BillingCatalogController::class, 'publish'])->name('products.publish');
            Route::post('/products/{product}/pause', [BillingCatalogController::class, 'pause'])->name('products.pause');
            Route::post('/payments/{payment}/refund', [\App\Http\Controllers\Admin\PaymentRefundController::class, 'store'])->middleware('throttle:10,1')->name('payments.refund');
            Route::post('/payments/{payment}/dispute', [\App\Http\Controllers\Admin\PaymentRefundController::class, 'dispute'])->middleware('throttle:10,1')->name('payments.dispute');
            Route::post('/entitlements/adjust', [\App\Http\Controllers\Admin\EntitlementAdjustmentController::class, 'store'])->middleware('throttle:10,1')->name('entitlements.adjust');
        });

        Route::prefix('mock-exams')->name('admin.mock-exams.')->middleware('can:mock.blueprints.manage')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Admin\MockExamBlueprintController::class, 'index'])->name('index');
            Route::get('/create', [\App\Http\Controllers\Admin\MockExamBlueprintController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\Admin\MockExamBlueprintController::class, 'store'])->name('store');
            Route::get('/{blueprint}', [\App\Http\Controllers\Admin\MockExamBlueprintController::class, 'show'])->name('show');
            Route::post('/{blueprint}/publish', [\App\Http\Controllers\Admin\MockExamBlueprintController::class, 'publish'])->name('publish');
            Route::post('/{blueprint}/pause', [\App\Http\Controllers\Admin\MockExamBlueprintController::class, 'pause'])->name('pause');
        });

        Route::get('/ai-usage/ocr', [AiUsageController::class, 'ocr'])
            ->middleware('can:ai.usage.view')->name('admin.ai-usage.ocr');
        Route::prefix('ai-credits')->name('admin.ai-credits.')->middleware('can:ai.credits.adjust')->group(function (): void {
            Route::get('/', [AiCreditAdjustmentController::class, 'index'])->name('index');
            Route::post('/', [AiCreditAdjustmentController::class, 'store'])
                ->middleware(['throttle:10,1', \App\Http\Middleware\RequireRecentAdminMfa::class])->name('store');
        });

        Route::prefix('content')->name('admin.content.')->group(function (): void {
            Route::middleware('can:content.sources.access')->get('/sources', [ContentSourceController::class, 'index'])->name('sources.index');
            Route::middleware('can:content.sources.manage')->group(function (): void {
                Route::get('/sources/create', [ContentSourceController::class, 'create'])->name('sources.create');
                Route::post('/sources', [ContentSourceController::class, 'store'])->name('sources.store');
            });
            Route::post('/sources/{source}/review', [ContentSourceController::class, 'review'])
                ->middleware('can:content.sources.review')->name('sources.review');

            Route::middleware('can:content.questions.access')->group(function (): void {
                Route::get('/topics', [TopicController::class, 'index'])->name('topics.index');
                Route::post('/topics', [TopicController::class, 'store'])->middleware('can:content.questions.manage')->name('topics.store');
                Route::get('/questions', [AdminQuestionController::class, 'index'])->name('questions.index');
                Route::get('/questions/quality', [QuestionQualityController::class, 'index'])->name('questions.quality');
                Route::get('/questions/bulk', [QuestionBulkController::class, 'index'])->name('questions.bulk');
                Route::get('/questions/bulk/template', [QuestionBulkController::class, 'template'])->name('questions.bulk.template');
                Route::get('/questions/create', [AdminQuestionController::class, 'create'])->middleware('can:content.questions.manage')->name('questions.create');
                Route::get('/questions/{question}', [AdminQuestionController::class, 'show'])->name('questions.show');
            });
            Route::middleware('can:content.questions.review')->group(function (): void {
                Route::get('/theory-responses', [\App\Http\Controllers\Admin\TheoryGradingController::class, 'index'])->name('theory-responses.index');
                Route::post('/theory-responses/{response}/grade', [\App\Http\Controllers\Admin\TheoryGradingController::class, 'grade'])->middleware('throttle:30,1')->name('theory-responses.grade');
                Route::get('/reports', [AdminQuestionReportController::class, 'index'])->name('reports.index');
                Route::post('/reports/{report}/review', [AdminQuestionReportController::class, 'update'])->name('reports.update');
            });
            Route::middleware('can:content.questions.manage')->group(function (): void {
                Route::post('/questions', [AdminQuestionController::class, 'store'])->name('questions.store');
                Route::post('/questions/bulk/preview', [QuestionBulkController::class, 'preview'])->middleware('throttle:5,1')->name('questions.bulk.preview');
                Route::post('/questions/bulk/commit', [QuestionBulkController::class, 'commit'])->middleware('throttle:5,1')->name('questions.bulk.commit');
                Route::post('/questions/{question}/submit-review', [AdminQuestionController::class, 'submitForReview'])->name('questions.submit-review');
                Route::get('/questions/{question}/revise', [AdminQuestionController::class, 'editRevision'])->name('questions.revise');
                Route::post('/questions/{question}/revisions', [AdminQuestionController::class, 'storeRevision'])->name('questions.revisions.store');
            });
            Route::post('/questions/bulk/export', [QuestionBulkController::class, 'export'])
                ->middleware(['can:content.questions.review', 'throttle:5,1', \App\Http\Middleware\RequireRecentAdminMfa::class])->name('questions.bulk.export');
            Route::post('/questions/{question}/answers/{answerKey}/verify', [AdminQuestionController::class, 'verifyAnswer'])
                ->middleware('can:content.questions.review')->name('questions.answers.verify');
            Route::post('/questions/{question}/explanations/{explanation}/verify', [AdminQuestionController::class, 'verifyExplanation'])
                ->middleware('can:content.questions.review')->name('questions.explanations.verify');
            Route::post('/questions/{question}/publish', [AdminQuestionController::class, 'publish'])
                ->middleware('can:content.questions.review')->name('questions.publish');
            Route::post('/questions/{question}/reject-revision', [AdminQuestionController::class, 'rejectRevision'])
                ->middleware('can:content.questions.review')->name('questions.reject-revision');
            Route::post('/questions/{question}/retire', [AdminQuestionController::class, 'retire'])
                ->middleware('can:content.questions.review')->name('questions.retire');
        });
});

Route::post('/billing/paystack/webhook', [BillingController::class, 'webhook'])->middleware('throttle:paystack-webhook')->name('billing.paystack.webhook');

Route::get('/exams', [ExamCatalogueController::class, 'index'])->name('exams.index');
Route::get('/exams/{examBody:code}/{examCode}', [ExamCatalogueController::class, 'show'])->name('exams.show');
