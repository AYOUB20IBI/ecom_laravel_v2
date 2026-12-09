<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->mediumText('custom_css')->nullable()->after('builder_css');
            $table->mediumText('custom_js')->nullable()->after('custom_css'); // owner only
        });

        Schema::table('page_templates', function (Blueprint $table) {
            $table->mediumText('custom_css')->nullable()->after('css');
            $table->mediumText('custom_js')->nullable()->after('custom_css');
            // Header / footer: the active one replaces the default storefront header / footer.
            $table->boolean('is_active')->default(false)->after('kind');
            $table->index(['kind', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::table('page_templates', function (Blueprint $table) {
            $table->dropIndex(['kind', 'is_active']);
            $table->dropColumn(['custom_css', 'custom_js', 'is_active']);
        });
        Schema::table('pages', function (Blueprint $table) {
            $table->dropColumn(['custom_css', 'custom_js']);
        });
    }
};
