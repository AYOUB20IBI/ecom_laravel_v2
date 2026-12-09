<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->string('editor', 20)->default('rich')->after('slug'); // rich | builder
            $table->longText('builder')->nullable()->after('body');       // GrapesJS project data (JSON)
            $table->mediumText('builder_css')->nullable()->after('builder');
        });

        Schema::create('page_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('kind', 20)->default('page')->index(); // page | section
            $table->longText('project');                          // GrapesJS project data (JSON)
            $table->longText('html')->nullable();
            $table->mediumText('css')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_templates');
        Schema::table('pages', function (Blueprint $table) {
            $table->dropColumn(['editor', 'builder', 'builder_css']);
        });
    }
};
