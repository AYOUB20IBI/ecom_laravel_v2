<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Card templates (loop grid / carousel) know which data they display. */
    public function up(): void
    {
        Schema::table('page_templates', function (Blueprint $table) {
            $table->string('source', 20)->nullable()->after('kind');
        });
    }

    public function down(): void
    {
        Schema::table('page_templates', function (Blueprint $table) {
            $table->dropColumn('source');
        });
    }
};
