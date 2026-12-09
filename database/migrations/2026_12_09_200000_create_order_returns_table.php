<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence')->default(1); // #1001-R1, #1001-R2…
            $table->string('type', 20)->default('return'); // return, exchange
            $table->string('status', 20)->default('requested')->index(); // requested, received, closed, cancelled
            $table->json('items'); // [{order_item_id, quantity}]
            $table->json('exchange_items')->nullable(); // [{variant_id, quantity}]
            $table->string('reason', 60)->nullable();
            $table->text('note')->nullable();
            $table->boolean('restocked')->default(false);
            $table->foreignId('exchange_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['order_id', 'sequence']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_returns');
    }
};
