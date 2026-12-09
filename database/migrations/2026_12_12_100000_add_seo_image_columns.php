<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Image de partage (Open Graph) chosen for search and social networks; null = automatic. */
return new class extends Migration
{
    private const TABLES = ['products', 'collections', 'pages', 'blog_posts'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->string('seo_image_path')->nullable();
                $t->string('seo_image_alt', 190)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['seo_image_path', 'seo_image_alt']));
        }
    }
};
