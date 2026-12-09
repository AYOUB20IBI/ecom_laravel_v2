<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Modèle de mise en page (PageTemplate « product » / « collection ») choisi pour une fiche; null = modèle par défaut. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['products', 'collections'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->foreignId('template_id')->nullable()->constrained('page_templates')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['products', 'collections'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropConstrainedForeignId('template_id');
            });
        }
    }
};
