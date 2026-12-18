<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->string('refund_status', 32)->default('none')->after('status');
            $table->decimal('refunded_amount', 12, 2)->nullable()->after('refund_status');
            $table->timestamp('refunded_at')->nullable()->after('refunded_amount');
            $table->string('refund_reference', 191)->nullable()->after('refunded_at');
            $table->text('refund_reason')->nullable()->after('refund_reference');
            $table->string('dispute_status', 32)->default('none')->after('refund_reason');
            $table->timestamp('disputed_at')->nullable()->after('dispute_status');
            $table->text('dispute_reason')->nullable()->after('disputed_at');
            $table->index(['refund_status']);
            $table->index(['dispute_status']);
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropIndex(['refund_status']);
            $table->dropIndex(['dispute_status']);
            $table->dropColumn([
                'refund_status', 'refunded_amount', 'refunded_at', 'refund_reference', 'refund_reason',
                'dispute_status', 'disputed_at', 'dispute_reason',
            ]);
        });
    }
};