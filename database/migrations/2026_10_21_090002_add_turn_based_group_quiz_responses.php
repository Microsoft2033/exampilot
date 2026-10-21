<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_quizzes', function (Blueprint $table): void {
            $table->timestamp('started_at')->nullable()->after('expires_at');
        });

        Schema::create('student_quiz_responses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_quiz_id')->constrained('student_quizzes')->cascadeOnDelete();
            $table->foreignId('student_quiz_question_id')->constrained('student_quiz_questions')->cascadeOnDelete();
            $table->foreignId('student_quiz_participant_id')->constrained('student_quiz_participants')->cascadeOnDelete();
            $table->char('selected_option', 1);
            $table->boolean('is_correct');
            $table->timestamps();
            $table->unique('student_quiz_question_id');
            $table->index(['student_quiz_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_quiz_responses');
        Schema::table('student_quizzes', function (Blueprint $table): void {
            $table->dropColumn('started_at');
        });
    }
};
