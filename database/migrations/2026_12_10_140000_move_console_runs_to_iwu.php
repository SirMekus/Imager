<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The admin console is now the sirmekus/iwu package, which keeps its own
 * history in iwu_runs. Moves the old history there and drops console_runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('console_runs')) {
            return;
        }

        DB::transaction(function (): void {
            $names = DB::table('users')->pluck('name', 'id');

            DB::table('console_runs')->orderBy('id')->each(function (object $run) use ($names): void {
                DB::table('iwu_runs')->insert([
                    'user_id' => $run->user_id === null ? null : (string) $run->user_id,
                    'user_name' => $names[$run->user_id] ?? null,
                    'command' => $run->command,
                    'exit_code' => $run->exit_code,
                    'output' => $run->output,
                    'duration_ms' => $run->duration_ms,
                    'created_at' => $run->created_at,
                    'updated_at' => $run->updated_at,
                ]);
            });
        });

        Schema::drop('console_runs');
    }

    /** Brings the old table back empty; its history stays in iwu_runs. */
    public function down(): void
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
};
