<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('practice_sessions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_subject_id')->constrained()->restrictOnDelete();
            $table->string('session_type', 30)->default('custom');
            $table->json('filters')->nullable();
            $table->unsignedInteger('question_count');
            $table->string('status', 24)->default('in_progress');
            $table->timestamp('started_at');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status', 'created_at']);
            $table->index(['exam_subject_id', 'created_at']);
        });

        Schema::create('practice_session_questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('practice_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->restrictOnDelete();
            $table->foreignId('question_version_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('position');
            $table->decimal('marks_available', 7, 2)->nullable();
            $table->timestamps();
            $table->unique(['practice_session_id', 'position']);
            $table->index(['practice_session_id', 'question_id']);
        });

        Schema::create('practice_responses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('practice_session_question_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('response_payload')->nullable();
            $table->boolean('is_correct')->nullable();
            $table->decimal('marks_awarded', 7, 2)->nullable();
            $table->longText('feedback')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('evaluated_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('practice_responses');
        Schema::dropIfExists('practice_session_questions');
        Schema::dropIfExists('practice_sessions');
    }
};
