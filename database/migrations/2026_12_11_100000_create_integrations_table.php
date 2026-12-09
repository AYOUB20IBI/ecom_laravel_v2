<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Connected outside accounts (Google…): encrypted tokens, never in settings. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integrations', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 30)->unique();
            $table->text('credentials')->nullable(); // encrypted
            $table->json('settings')->nullable();
            $table->string('account_name', 190)->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integrations');
    }
};
