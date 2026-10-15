<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('exam_bodies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('code', 40)->unique();
            $table->text('description')->nullable();
            $table->string('website_url', 512)->nullable();
            $table->string('status', 24)->default('active');
            $table->timestamps();
        });

        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_body_id')->constrained()->restrictOnDelete();
            $table->string('name', 160);
            $table->string('code', 60);
            $table->string('level', 40)->nullable();
            $table->text('description')->nullable();
            $table->string('status', 24)->default('active');
            $table->timestamps();

            $table->unique(['exam_body_id', 'code']);
            $table->index(['status', 'name']);
        });

        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('name', 140);
            $table->string('code', 50)->nullable();
            $table->string('slug', 170)->unique();
            $table->text('description')->nullable();
            $table->string('status', 24)->default('active');
            $table->timestamps();

            $table->index(['status', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subjects');
        Schema::dropIfExists('exams');
        Schema::dropIfExists('exam_bodies');
    }
};
