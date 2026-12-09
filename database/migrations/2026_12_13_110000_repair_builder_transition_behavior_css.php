<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The CSS sanitizer turned « transition-behavior: » (written by the page builder) into « transition-blocked( »,
 * which broke every rule after it. Put the property back in the CSS already saved.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['page_templates' => ['css', 'custom_css'], 'pages' => ['builder_css', 'custom_css']] as $table => $columns) {
            foreach ($columns as $column) {
                DB::table($table)->where($column, 'like', '%transition-blocked(%')->orderBy('id')
                    ->each(fn ($row) => DB::table($table)->where('id', $row->id)
                        ->update([$column => str_replace('transition-blocked(', 'transition-behavior:', $row->{$column})]));
            }
        }
        cache()->forget('theme-part.header');
        cache()->forget('theme-part.footer');
    }

    public function down(): void {}
};
