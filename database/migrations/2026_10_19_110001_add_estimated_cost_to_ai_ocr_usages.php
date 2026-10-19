<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_ocr_usages', function (Blueprint $table): void {
            $table->decimal('input_cost_per_million_usd', 12, 6)->nullable();
            $table->decimal('output_cost_per_million_usd', 12, 6)->nullable();
            $table->decimal('estimated_cost_usd', 16, 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_ocr_usages', function (Blueprint $table): void {
            $table->dropColumn(['input_cost_per_million_usd', 'output_cost_per_million_usd', 'estimated_cost_usd']);
        });
    }
};
