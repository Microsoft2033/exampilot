<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('past_question_search_caches', function (Blueprint $table): void {
            $table->id();
            $table->string('provider_key', 40);
            $table->char('criteria_hash', 64);
            $table->string('exam_type', 40)->nullable();
            $table->string('subject', 100)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->char('country', 2)->nullable();
            $table->json('questions');
            $table->timestamp('fetched_at');
            $table->timestamp('expires_at')->index();
            $table->timestamps();

            $table->unique(['provider_key', 'criteria_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('past_question_search_caches');
    }
};
