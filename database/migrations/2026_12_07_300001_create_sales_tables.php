<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('first_name', 80);
            $table->string('last_name', 80);
            $table->string('email', 190)->unique();
            $table->string('phone', 30)->nullable()->index();
            $table->string('password')->nullable(); // null = guest
            $table->timestamp('email_verified_at')->nullable();
            $table->boolean('accepts_marketing')->default(false)->index();
            $table->text('note')->nullable();
            $table->json('tags')->nullable();
            $table->unsignedInteger('orders_count')->default(0);
            $table->decimal('total_spent', 10, 2)->default(0);
            $table->boolean('is_disabled')->default(false);
            $table->rememberToken();
            $table->timestamps();
            $table->index('created_at');
            $table->index(['last_name', 'first_name']);
        });

        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('first_name', 80);
            $table->string('last_name', 80);
            $table->string('phone', 30)->nullable();
            $table->string('address1', 190);
            $table->string('address2', 190)->nullable();
            $table->string('city', 120)->index();
            $table->string('zip', 20)->nullable();
            $table->char('country', 2)->default('MA');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('discounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('type', 20); // percentage | fixed | free_shipping
            $table->decimal('value', 10, 2)->default(0);
            $table->decimal('minimum_subtotal', 10, 2)->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->boolean('once_per_customer')->default(false);
            $table->unsignedInteger('used_count')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['is_active', 'starts_at', 'ends_at']);
        });

        Schema::create('shipping_zones', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->json('countries');
            $table->json('cities')->nullable();
            $table->timestamps();
        });

        Schema::create('shipping_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('zone_id')->constrained('shipping_zones')->cascadeOnDelete();
            $table->string('name', 120);
            $table->decimal('price', 10, 2)->default(0);
            $table->decimal('min_subtotal', 10, 2)->nullable();
            $table->unsignedInteger('max_weight_grams')->nullable();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('number')->nullable()->unique();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email', 190);
            $table->string('phone', 30)->nullable();
            $table->string('financial_status', 20)->default('pending')->index();
            $table->string('fulfillment_status', 20)->default('unfulfilled')->index();
            $table->decimal('subtotal', 10, 2);
            $table->string('discount_code', 40)->nullable()->index();
            $table->decimal('discount_total', 10, 2)->default(0);
            $table->string('shipping_title', 120)->nullable();
            $table->decimal('shipping_total', 10, 2)->default(0);
            $table->decimal('tax_total', 10, 2)->default(0);
            $table->decimal('total', 10, 2);
            $table->decimal('refunded_total', 10, 2)->default(0);
            $table->json('shipping_address');
            $table->json('billing_address')->nullable();
            $table->text('customer_note')->nullable();
            $table->json('tags')->nullable();
            $table->string('tracking_number', 120)->nullable();
            $table->string('tracking_url', 500)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamp('archived_at')->nullable()->index();
            $table->timestamp('placed_at')->index();
            $table->timestamps();
            $table->index(['financial_status', 'placed_at']);
            $table->index(['fulfillment_status', 'placed_at']);
            $table->index(['customer_id', 'placed_at']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 190);
            $table->string('variant_title', 190)->nullable();
            $table->string('sku', 80)->nullable();
            $table->decimal('price', 10, 2);
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('refunded_quantity')->default(0);
            $table->decimal('total', 10, 2);
            $table->timestamps();
        });

        Schema::create('order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 30);
            $table->text('message');
            $table->timestamps();
            $table->index(['order_id', 'created_at']);
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->boolean('restock')->default(false);
            $table->json('items');
            $table->string('reason', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->foreign('order_id')->references('id')->on('orders')->nullOnDelete();
        });

        Schema::create('blog_posts', function (Blueprint $table) {
            $table->id();
            $table->string('title', 190);
            $table->string('slug')->unique();
            $table->string('excerpt', 500)->nullable();
            $table->longText('body')->nullable();
            $table->string('image_path')->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->json('tags')->nullable();
            $table->string('seo_title', 70)->nullable();
            $table->string('seo_description', 320)->nullable();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_posts');
        Schema::table('inventory_movements', fn (Blueprint $table) => $table->dropForeign(['order_id']));
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('order_events');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('shipping_rates');
        Schema::dropIfExists('shipping_zones');
        Schema::dropIfExists('discounts');
        Schema::dropIfExists('customer_addresses');
        Schema::dropIfExists('customers');
    }
};
