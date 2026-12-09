<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collections', function (Blueprint $table) {
            $table->string('type', 20)->default('manual')->index()->after('slug'); // manual | automatic
            $table->json('rules')->nullable()->after('type');                       // [{field, operator, value}]
            $table->boolean('rules_match_all')->default(true)->after('rules');
        });
    }

    public function down(): void
    {
        Schema::table('collections', function (Blueprint $table) {
            $table->dropColumn(['type', 'rules', 'rules_match_all']);
        });
    }
};
