<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_tutor_conversations', function (Blueprint $table): void {
            $table->string('mode', 30)->default('topic_tutor')->after('topic');
        });
    }

    public function down(): void
    {
        Schema::table('ai_tutor_conversations', function (Blueprint $table): void {
            $table->dropColumn('mode');
        });
    }
};
