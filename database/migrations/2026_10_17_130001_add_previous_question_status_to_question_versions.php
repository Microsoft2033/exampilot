<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('question_versions', function (Blueprint $table): void {
            $table->string('previous_question_status', 24)->nullable()->after('change_summary');
        });
    }

    public function down(): void
    {
        Schema::table('question_versions', function (Blueprint $table): void {
            $table->dropColumn('previous_question_status');
        });
    }
};
