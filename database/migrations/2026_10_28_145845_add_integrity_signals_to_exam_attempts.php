<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_attempts', function (Blueprint $table): void {
            $table->json('integrity_signals')->nullable()->after('result_summary');
        });
        Schema::table('exam_attempt_responses', function (Blueprint $table): void {
            $table->boolean('flagged_for_review')->default(false)->after('evaluation_status');
        });
    }

    public function down(): void
    {
        Schema::table('exam_attempt_responses', function (Blueprint $table): void {
            $table->dropColumn('flagged_for_review');
        });
        Schema::table('exam_attempts', function (Blueprint $table): void {
            $table->dropColumn('integrity_signals');
        });
    }
};