<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('question_reports', function (Blueprint $table): void {
            $table->timestamp('question_blocked_at')->nullable();
            $table->timestamp('question_restored_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('question_reports', function (Blueprint $table): void {
            $table->dropColumn(['question_blocked_at', 'question_restored_at']);
        });
    }
};
