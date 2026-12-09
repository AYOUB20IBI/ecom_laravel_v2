<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Cash on delivery: the team calls / WhatsApps the customer before shipping.
            $table->string('confirmation_status', 20)->nullable()->after('fulfillment_status'); // pending, confirmed, unreachable, declined
            $table->unsignedTinyInteger('confirmation_attempts')->default(0)->after('confirmation_status');
            $table->timestamp('last_contact_at')->nullable()->after('confirmation_attempts');
            $table->timestamp('confirmed_at')->nullable()->after('last_contact_at');
            $table->index(['confirmation_status', 'placed_at']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['confirmation_status', 'placed_at']);
            $table->dropColumn(['confirmation_status', 'confirmation_attempts', 'last_contact_at', 'confirmed_at']);
        });
    }
};
