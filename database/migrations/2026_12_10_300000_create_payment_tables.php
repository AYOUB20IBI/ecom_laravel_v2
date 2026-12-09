<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Moyens de paiement (Paramètres › Paiements): paiement à la livraison, Stripe, PayPal, Payzone. */
    public function up(): void
    {
        Schema::create('payment_providers', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20)->unique(); // cod | stripe | paypal | payzone
            $table->boolean('is_active')->default(false);
            $table->string('mode', 10)->default('test'); // test | live
            $table->string('connection', 10)->nullable(); // oauth | manual
            $table->text('credentials')->nullable(); // encrypted JSON, never shown back
            $table->json('settings')->nullable();
            $table->string('account_name', 190)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->unsignedTinyInteger('position')->default(0);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        // Cash on delivery was already how every order is paid: it starts active.
        DB::table('payment_providers')->insert([
            'provider' => 'cod', 'is_active' => true, 'mode' => 'live', 'position' => 0,
            'settings' => json_encode(['instructions' => 'Vous payez en espèces au livreur à la réception de votre commande.']),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Schema::table('orders', function (Blueprint $table) {
            $table->string('payment_method', 20)->nullable()->after('financial_status')->index();
            $table->string('payment_reference', 190)->nullable()->after('payment_method');
        });

        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20);
            $table->string('kind', 20)->default('sale'); // sale
            $table->string('status', 20); // success | failure | mismatch
            $table->decimal('amount', 10, 2);
            $table->char('currency', 3);
            $table->string('reference', 190);
            $table->json('data')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'reference', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_transactions');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['payment_method']);
            $table->dropColumn(['payment_method', 'payment_reference']);
        });
        Schema::dropIfExists('payment_providers');
    }
};
