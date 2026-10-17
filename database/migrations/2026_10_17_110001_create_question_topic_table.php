<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_topics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['question_id', 'topic_id']);
            $table->index(['topic_id', 'question_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_topics');
    }
};
