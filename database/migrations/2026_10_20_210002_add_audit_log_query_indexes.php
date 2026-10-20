<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->dropIndex('audit_logs_event_type_index');
            $table->index(['created_at', 'id'], 'audit_logs_created_id_idx');
            $table->index(['event_type', 'created_at', 'id'], 'audit_logs_event_created_id_idx');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->dropIndex('audit_logs_created_id_idx');
            $table->dropIndex('audit_logs_event_created_id_idx');
            $table->index('event_type', 'audit_logs_event_type_index');
        });
    }
};
