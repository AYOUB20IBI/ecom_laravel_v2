<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Champs méta (b7al Shopify): definitions per resource type + one value per resource. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('metafield_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('owner_type', 30);
            $table->string('name', 120);
            $table->string('namespace', 40)->default('custom');
            $table->string('key', 60);
            $table->string('type', 30);
            $table->string('description', 255)->nullable();
            $table->json('validations')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['owner_type', 'namespace', 'key']);
            $table->index(['owner_type', 'position']);
        });

        Schema::create('metafields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('definition_id')->constrained('metafield_definitions')->cascadeOnDelete();
            $table->string('owner_type', 30);
            $table->unsignedBigInteger('owner_id');
            $table->text('value');
            $table->timestamps();
            $table->unique(['definition_id', 'owner_id']);
            $table->index(['owner_type', 'owner_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('metafields');
        Schema::dropIfExists('metafield_definitions');
    }
};
