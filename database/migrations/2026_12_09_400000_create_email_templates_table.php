<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Only customized templates are stored; the others use the defaults in App\Support\EmailTemplates.
        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique(); // order_confirmation, shipping_confirmation…
            $table->string('subject', 190);
            $table->text('body'); // plain text with {{ variables }}, blank line = new paragraph
            $table->string('button_label', 60)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_templates');
    }
};
