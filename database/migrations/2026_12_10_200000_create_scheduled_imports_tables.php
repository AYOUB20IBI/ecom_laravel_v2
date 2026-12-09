<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tâches planifiées: a supplier file (SFTP, FTP, Google Drive, URL) read on a schedule to update stock, prices, positions. */
    public function up(): void
    {
        Schema::create('scheduled_imports', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->string('source', 20); // sftp | ftp | ftps | google_drive | url
            $table->string('host', 190)->nullable();
            $table->unsignedSmallInteger('port')->nullable();
            $table->string('username', 120)->nullable();
            $table->text('password')->nullable(); // encrypted
            $table->string('remote_path', 500)->nullable();
            $table->string('url', 1000)->nullable();
            $table->string('host_fingerprint', 100)->nullable(); // SFTP: SHA256 of the server key
            $table->string('sheet', 60)->nullable();
            $table->string('match_by', 20)->default('sku'); // sku | barcode | handle
            $table->json('columns');
            $table->json('update_fields');
            $table->string('frequency', 20)->default('daily');
            $table->char('daily_at', 5)->default('06:00');
            $table->timestamp('next_run_at')->nullable()->index();
            $table->timestamp('last_run_at')->nullable();
            $table->string('last_status', 20)->nullable();
            $table->string('last_message', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['is_active', 'next_run_at']);
        });

        Schema::create('scheduled_import_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scheduled_import_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20); // running | success | failed
            $table->string('trigger', 20); // schedule | manual
            $table->unsignedInteger('rows')->default(0);
            $table->unsignedInteger('updated')->default(0);
            $table->unsignedInteger('unchanged')->default(0);
            $table->unsignedInteger('not_found')->default(0);
            $table->unsignedInteger('invalid')->default(0);
            $table->json('details')->nullable();
            $table->string('message', 500)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_import_runs');
        Schema::dropIfExists('scheduled_imports');
    }
};
