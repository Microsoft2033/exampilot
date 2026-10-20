<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_request_payloads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ai_request_id')->unique()->constrained('ai_requests')->cascadeOnDelete();
            $table->longText('payload');
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_request_payloads');
    }
};
