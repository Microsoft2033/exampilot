<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mock_exam_blueprint_sections')) {
            Schema::create('mock_exam_blueprint_sections', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('mock_exam_blueprint_id')->constrained()->cascadeOnDelete();
                $table->foreignId('exam_subject_id')->constrained()->restrictOnDelete();
                $table->foreignId('exam_year_id')->nullable()->constrained()->restrictOnDelete();
                $table->unsignedInteger('question_count');
                $table->unsignedInteger('position');
                $table->timestamps();
            });
        }

        $indexes = Schema::getIndexes('mock_exam_blueprint_sections');
        $hasUniquePosition = collect($indexes)->contains(
            fn (array $index): bool => $index['unique']
                && $index['columns'] === ['mock_exam_blueprint_id', 'position'],
        );
        $hasBlueprintSubjectIndex = collect($indexes)->contains(
            fn (array $index): bool => $index['columns'] === ['mock_exam_blueprint_id', 'exam_subject_id'],
        );

        Schema::table('mock_exam_blueprint_sections', function (Blueprint $table) use ($hasUniquePosition, $hasBlueprintSubjectIndex): void {
            if (! $hasUniquePosition) {
                $table->unique(['mock_exam_blueprint_id', 'position'], 'mock_blueprint_section_position_unique');
            }
            if (! $hasBlueprintSubjectIndex) {
                $table->index(['mock_exam_blueprint_id', 'exam_subject_id'], 'mock_blueprint_section_subject_index');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mock_exam_blueprint_sections');
    }
};