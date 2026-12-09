<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('alt')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index('original_name');
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('title', 190);
            $table->string('slug')->unique();
            $table->longText('description')->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->string('vendor', 120)->nullable()->index();
            $table->string('product_type', 120)->nullable()->index();
            $table->json('tags')->nullable();
            $table->string('seo_title', 70)->nullable();
            $table->string('seo_description', 320)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
            $table->index('title');
            $table->index('created_at');
        });

        Schema::create('product_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->json('values');
            $table->unsignedTinyInteger('position')->default(1);
            $table->timestamps();
        });

        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('alt')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->index(['product_id', 'position']);
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('option1', 60)->nullable();
            $table->string('option2', 60)->nullable();
            $table->string('option3', 60)->nullable();
            $table->string('sku', 80)->nullable()->unique();
            $table->string('barcode', 80)->nullable();
            $table->decimal('price', 10, 2)->default(0);
            $table->decimal('compare_at_price', 10, 2)->nullable();
            $table->decimal('cost', 10, 2)->nullable();
            $table->boolean('track_inventory')->default(true);
            $table->integer('stock')->default(0);
            $table->boolean('continue_selling')->default(false);
            $table->unsignedInteger('weight_grams')->nullable();
            $table->foreignId('image_id')->nullable()->constrained('product_images')->nullOnDelete();
            $table->unsignedSmallInteger('position')->default(1);
            $table->timestamps();
            $table->index(['product_id', 'position']);
            $table->index('stock');
        });

        Schema::create('collections', function (Blueprint $table) {
            $table->id();
            $table->string('title', 190);
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();
            $table->string('sort_order', 20)->default('manual');
            $table->boolean('is_published')->default(true)->index();
            $table->string('seo_title', 70)->nullable();
            $table->string('seo_description', 320)->nullable();
            $table->timestamps();
        });

        Schema::create('collection_product', function (Blueprint $table) {
            $table->foreignId('collection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->primary(['collection_id', 'product_id']);
            $table->index('product_id');
        });

        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->integer('change');
            $table->integer('stock_after')->nullable();
            $table->string('reason', 30);
            $table->unsignedBigInteger('order_id')->nullable()->index(); // FK added with the orders table (phase 4)
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['variant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
        Schema::dropIfExists('collection_product');
        Schema::dropIfExists('collections');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('product_images');
        Schema::dropIfExists('product_options');
        Schema::dropIfExists('products');
        Schema::dropIfExists('media');
    }
};
