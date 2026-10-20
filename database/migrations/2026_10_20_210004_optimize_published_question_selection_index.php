<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table): void {
            $table->index(
                ['exam_subject_id', 'status', 'question_type', 'exam_year_id'],
                'questions_practice_selection_idx',
            );
            $table->dropIndex('questions_exam_subject_id_exam_year_id_status_index');
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table): void {
            $table->index(['exam_subject_id', 'exam_year_id', 'status']);
            $table->dropIndex('questions_practice_selection_idx');
        });
    }
};
