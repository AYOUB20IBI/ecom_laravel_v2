<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_cards', function (Blueprint $table) {
            $table->id();
            // The full code is shown once at creation; only its hash and last 4 characters are kept.
            $table->char('code_hash', 64)->unique();
            $table->char('last_characters', 4);
            $table->decimal('initial_value', 10, 2);
            $table->decimal('balance', 10, 2);
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->text('note')->nullable();
            $table->date('expires_on')->nullable()->index();
            $table->timestamp('disabled_at')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('gift_card_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gift_card_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 10, 2); // + credit, − debit
            $table->string('note', 255)->nullable();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_card_transactions');
        Schema::dropIfExists('gift_cards');
    }
};
