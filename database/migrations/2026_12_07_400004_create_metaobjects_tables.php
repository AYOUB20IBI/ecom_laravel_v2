<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Métaobjets (b7al Shopify): custom content types with their own fields, and their entries. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('metaobject_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('type', 60)->unique();
            $table->string('description', 255)->nullable();
            $table->json('fields'); // [{key, name, type, required, description, validations}]
            $table->string('display_field', 60)->nullable();
            $table->timestamps();
        });

        Schema::create('metaobjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('definition_id')->constrained('metaobject_definitions')->cascadeOnDelete();
            $table->string('handle', 120);
            $table->string('display_name', 255)->nullable();
            $table->json('values');
            $table->timestamps();
            $table->unique(['definition_id', 'handle']);
            $table->index(['definition_id', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('metaobjects');
        Schema::dropIfExists('metaobject_definitions');
    }
};
