<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_sources', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 200);
            $table->string('source_type', 40);
            $table->string('source_url', 1000)->nullable();
            $table->string('rights_status', 40)->default('pending_review');
            $table->string('rights_holder', 200)->nullable();
            $table->string('license_reference', 255)->nullable();
            $table->timestamp('license_start_at')->nullable();
            $table->timestamp('license_end_at')->nullable();
            $table->json('permitted_uses')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['rights_status', 'license_end_at']);
        });

        Schema::create('questions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('exam_subject_id')->constrained('exam_subjects')->restrictOnDelete();
            $table->foreignId('exam_year_id')->nullable()->constrained('exam_years')->restrictOnDelete();
            $table->string('paper_code', 80)->nullable();
            $table->string('question_number', 40)->nullable();
            $table->string('question_type', 30)->default('single_choice');
            $table->string('difficulty', 20)->nullable();
            $table->decimal('marks', 7, 2)->nullable();
            $table->string('status', 24)->default('draft');
            $table->foreignId('current_version_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['exam_subject_id', 'exam_year_id', 'status']);
            $table->index(['status', 'question_type', 'difficulty']);
            $table->index(['exam_year_id', 'paper_code', 'question_number']);
            $table->index('current_version_id');
        });

        Schema::create('question_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('question_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version_number');
            $table->longText('stem');
            $table->text('instructions')->nullable();
            $table->string('answer_format', 40)->nullable();
            $table->string('language_code', 12)->default('en');
            $table->foreignId('source_id')->nullable()->constrained('content_sources')->restrictOnDelete();
            $table->string('source_page', 40)->nullable();
            $table->string('source_reference', 255)->nullable();
            $table->char('content_fingerprint', 64)->nullable();
            $table->text('change_summary')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['question_id', 'version_number']);
            $table->index(['source_id', 'content_fingerprint']);
        });

        Schema::create('question_options', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('question_version_id')->constrained()->restrictOnDelete();
            $table->string('option_key', 12);
            $table->longText('option_text');
            $table->unsignedSmallInteger('sort_order');
            $table->timestamps();

            $table->unique(['question_version_id', 'option_key']);
            $table->unique(['question_version_id', 'sort_order']);
        });

        Schema::create('question_answer_keys', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('question_version_id')->constrained()->restrictOnDelete();
            $table->string('answer_type', 30);
            $table->json('answer_payload');
            $table->json('accepted_answers')->nullable();
            $table->longText('marking_notes')->nullable();
            $table->decimal('marks_available', 7, 2)->nullable();
            $table->string('verification_status', 24)->default('unverified');
            $table->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('source_id')->nullable()->constrained('content_sources')->restrictOnDelete();
            $table->timestamps();

            $table->index(['question_version_id', 'verification_status'], 'qak_version_verification_idx');
            $table->index(['source_id', 'verification_status']);
        });

        Schema::create('question_explanations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('question_version_id')->constrained()->restrictOnDelete();
            $table->longText('body');
            $table->string('explanation_type', 24);
            $table->string('verification_status', 24)->default('unreviewed');
            $table->foreignId('source_id')->nullable()->constrained('content_sources')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['question_version_id', 'verification_status'], 'qex_version_verification_idx');
        });

        Schema::create('question_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('question_id')->constrained()->restrictOnDelete();
            $table->foreignId('question_version_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->string('review_type', 32);
            $table->string('decision', 24);
            $table->text('comments')->nullable();
            $table->dateTime('reviewed_at');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['question_id', 'review_type', 'reviewed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_reviews');
        Schema::dropIfExists('question_explanations');
        Schema::dropIfExists('question_answer_keys');
        Schema::dropIfExists('question_options');
        Schema::dropIfExists('question_versions');
        Schema::dropIfExists('questions');
        Schema::dropIfExists('content_sources');
    }
};
