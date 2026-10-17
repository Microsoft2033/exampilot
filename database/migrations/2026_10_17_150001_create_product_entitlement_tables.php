<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 80)->unique();
            $table->string('name', 180);
            $table->text('description')->nullable();
            $table->string('product_type', 30);
            $table->string('status', 24)->default('draft');
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['product_type', 'status']);
        });

        Schema::create('prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->char('currency', 3);
            $table->decimal('amount', 12, 2);
            $table->string('billing_interval', 20)->nullable();
            $table->unsignedSmallInteger('interval_count')->nullable();
            $table->boolean('is_active')->default(false);
            $table->timestamp('effective_from');
            $table->timestamp('effective_until')->nullable();
            $table->timestamps();
            $table->index(['product_id', 'currency', 'is_active']);
        });

        Schema::create('product_entitlements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('entitlement_key', 100);
            $table->json('value')->nullable();
            $table->timestamps();
            $table->unique(['product_id', 'entitlement_key']);
        });

        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('order_item_id')->nullable();
            $table->string('status', 24)->default('pending');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->boolean('auto_renew')->default(false);
            $table->timestamps();
            $table->index(['user_id', 'status', 'ends_at']);
            $table->index(['status', 'ends_at']);
        });

        Schema::create('user_entitlements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('entitlement_key', 100);
            $table->json('value')->nullable();
            $table->string('source_type', 40);
            $table->string('source_id', 100)->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('status', 24)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'entitlement_key', 'status']);
            $table->index(['ends_at', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_entitlements');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('product_entitlements');
        Schema::dropIfExists('prices');
        Schema::dropIfExists('products');
    }
};
