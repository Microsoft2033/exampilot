<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_quiz_questions', function (Blueprint $table): void {
            $table->timestamp('turn_expires_at')->nullable()->after('explanation');
        });

        Schema::table('student_quiz_participants', function (Blueprint $table): void {
            $table->unsignedSmallInteger('current_question_position')->default(1)->after('score');
            $table->timestamp('question_expires_at')->nullable()->after('current_question_position');
        });

    }

    public function down(): void
    {
        Schema::table('student_quiz_participants', function (Blueprint $table): void {
            $table->dropColumn(['current_question_position', 'question_expires_at']);
        });

        Schema::table('student_quiz_questions', function (Blueprint $table): void {
            $table->dropColumn('turn_expires_at');
        });
    }
};
