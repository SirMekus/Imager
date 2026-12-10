<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit trail for artisan commands run from the admin console page: who ran
 * what, when, and what it printed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('console_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('command', 500);
            $table->integer('exit_code');
            $table->text('output');
            $table->unsignedInteger('duration_ms');
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('console_runs');
    }
};
