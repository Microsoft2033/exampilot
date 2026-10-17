<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 24)->default('pending');
            $table->char('currency', 3);
            $table->decimal('subtotal', 12, 2);
            $table->decimal('discount_total', 12, 2)->default(0);
            $table->decimal('tax_total', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->string('idempotency_key', 100);
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'idempotency_key']);
            $table->index(['user_id', 'status', 'created_at']);
        });

        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('price_id')->constrained('prices')->restrictOnDelete();
            $table->string('product_name_snapshot', 180);
            $table->json('entitlements_snapshot')->nullable();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->decimal('unit_amount', 12, 2);
            $table->decimal('line_total', 12, 2);
            $table->timestamps();
            $table->index('order_id');
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->foreign('order_item_id')->references('id')->on('order_items')->nullOnDelete();
        });

        Schema::table('user_entitlements', function (Blueprint $table): void {
            $table->unique(['user_id', 'entitlement_key', 'source_type', 'source_id'], 'user_entitlements_source_unique');
        });

        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('gateway', 40);
            $table->string('gateway_reference', 180)->nullable();
            $table->string('idempotency_key', 100);
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3);
            $table->string('status', 24)->default('initiated');
            $table->string('gateway_status', 100)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('failure_code', 80)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['gateway', 'gateway_reference']);
            $table->unique(['gateway', 'idempotency_key']);
            $table->index(['order_id', 'status']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('payment_webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->string('gateway', 40);
            $table->string('event_id', 180);
            $table->string('event_type', 120);
            $table->boolean('signature_valid');
            $table->string('processing_status', 24)->default('received');
            $table->char('payload_hash', 64);
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
            $table->string('failure_code', 80)->nullable();
            $table->timestamps();
            $table->unique(['gateway', 'event_id']);
            $table->index(['processing_status', 'received_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_webhook_events');
        Schema::dropIfExists('payments');
        Schema::table('user_entitlements', fn (Blueprint $table) => $table->dropUnique('user_entitlements_source_unique'));
        Schema::table('subscriptions', fn (Blueprint $table) => $table->dropForeign(['order_item_id']));
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
