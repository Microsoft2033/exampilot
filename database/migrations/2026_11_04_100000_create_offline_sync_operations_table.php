<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offline_sync_operations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('practice_session_id')->constrained()->cascadeOnDelete();
            $table->uuid('operation_id');
            $table->char('payload_hash', 64);
            $table->timestamps();
            $table->unique(['user_id', 'practice_session_id', 'operation_id'], 'offline_sync_user_session_op_unique');
            $table->index(['practice_session_id', 'user_id'], 'offline_sync_session_user_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offline_sync_operations');
    }
};
