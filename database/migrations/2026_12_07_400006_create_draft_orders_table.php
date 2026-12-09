<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('draft_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email', 190)->nullable();
            $table->string('phone', 30)->nullable();
            // [{variant_id, quantity}] — no prices: always read from product_variants (règle 1).
            $table->json('items');
            $table->string('discount_code', 40)->nullable();
            $table->json('shipping_address')->nullable();
            $table->text('note')->nullable();
            $table->string('status', 20)->default('open')->index(); // open | completed
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('draft_orders');
    }
};
