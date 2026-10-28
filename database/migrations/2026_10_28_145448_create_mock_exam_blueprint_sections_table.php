<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mock_exam_blueprint_sections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mock_exam_blueprint_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_subject_id')->constrained()->restrictOnDelete();
            $table->foreignId('exam_year_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('question_count');
            $table->unsignedInteger('position');
            $table->timestamps();
            $table->unique(['mock_exam_blueprint_id', 'position']);
            $table->index(['mock_exam_blueprint_id', 'exam_subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mock_exam_blueprint_sections');
    }
};