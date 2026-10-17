<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_attempts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_subject_id')->constrained()->restrictOnDelete();
            $table->foreignId('exam_year_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('mode', 24)->default('timed');
            $table->unsignedInteger('duration_seconds');
            $table->string('status', 24)->default('in_progress');
            $table->timestamp('started_at');
            $table->timestamp('deadline_at');
            $table->timestamp('submitted_at')->nullable();
            $table->decimal('score', 9, 2)->nullable();
            $table->decimal('max_score', 9, 2)->nullable();
            $table->decimal('percentage', 6, 2)->nullable();
            $table->json('result_summary')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status', 'created_at']);
            $table->index(['exam_subject_id', 'submitted_at']);
        });

        Schema::create('exam_attempt_questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exam_attempt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->restrictOnDelete();
            $table->foreignId('question_version_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('position');
            $table->decimal('marks_available', 7, 2)->nullable();
            $table->timestamps();
            $table->unique(['exam_attempt_id', 'position']);
            $table->index(['exam_attempt_id', 'question_id']);
        });

        Schema::create('exam_attempt_responses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exam_attempt_question_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('response_payload')->nullable();
            $table->decimal('marks_awarded', 7, 2)->nullable();
            $table->boolean('is_correct')->nullable();
            $table->string('evaluation_status', 24)->default('pending');
            $table->longText('feedback')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('evaluated_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_attempt_responses');
        Schema::dropIfExists('exam_attempt_questions');
        Schema::dropIfExists('exam_attempts');
    }
};
