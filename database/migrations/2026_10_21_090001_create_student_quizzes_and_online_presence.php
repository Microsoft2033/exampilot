<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('last_seen_at')->nullable()->index();
        });

        Schema::create('student_quizzes', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('topic', 160);
            $table->unsignedSmallInteger('question_count');
            $table->string('mode', 20);
            $table->string('status', 20)->default('open');
            $table->timestamp('expires_at')->index();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'mode', 'created_at']);
        });

        Schema::create('student_quiz_questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_quiz_id')->constrained('student_quizzes')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->text('question');
            $table->json('options');
            $table->char('answer', 1);
            $table->text('explanation');
            $table->timestamps();
            $table->unique(['student_quiz_id', 'position']);
        });

        Schema::create('student_quiz_participants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_quiz_id')->constrained('student_quizzes')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20)->default('invited');
            $table->json('answers')->nullable();
            $table->unsignedSmallInteger('score')->nullable();
            $table->timestamp('invited_at')->nullable();
            $table->timestamp('joined_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['student_quiz_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_quiz_participants');
        Schema::dropIfExists('student_quiz_questions');
        Schema::dropIfExists('student_quizzes');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['last_seen_at']);
            $table->dropColumn('last_seen_at');
        });
    }
};
