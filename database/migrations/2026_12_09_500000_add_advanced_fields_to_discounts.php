<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discounts', function (Blueprint $table) {
            $table->string('code', 40)->nullable()->change(); // null for automatic discounts
            $table->string('method', 20)->default('code')->after('id')->index(); // code | automatic
            $table->string('title', 120)->nullable()->after('code'); // shown to customers for automatic discounts
            $table->string('applies_to', 20)->default('all')->after('value'); // all | collections | products
            $table->json('target_ids')->nullable()->after('applies_to');
            $table->unsignedSmallInteger('minimum_quantity')->nullable()->after('minimum_subtotal');
            // Achetez X, obtenez Y: value = % off the Y items (100 = offert)
            $table->unsignedSmallInteger('buy_quantity')->nullable()->after('minimum_quantity');
            $table->unsignedSmallInteger('get_quantity')->nullable()->after('buy_quantity');
            $table->string('get_applies_to', 20)->nullable()->after('get_quantity'); // same | collections | products
            $table->json('get_target_ids')->nullable()->after('get_applies_to');
            $table->unsignedSmallInteger('max_uses_per_order')->nullable()->after('get_target_ids');
        });
    }

    public function down(): void
    {
        Schema::table('discounts', function (Blueprint $table) {
            $table->dropColumn(['method', 'title', 'applies_to', 'target_ids', 'minimum_quantity', 'buy_quantity', 'get_quantity', 'get_applies_to', 'get_target_ids', 'max_uses_per_order']);
        });
    }
};
