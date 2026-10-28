<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mock_exam_blueprints', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 191);
            $table->string('exam_type', 32);
            $table->unsignedInteger('duration_minutes');
            $table->string('status', 24)->default('draft');
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['exam_type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mock_exam_blueprints');
    }
};