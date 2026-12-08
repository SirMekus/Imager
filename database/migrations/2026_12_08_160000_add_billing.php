<?php

use App\Enums\Currency;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Credit balances.
 *
 * Money columns are integer nano units (1/1_000_000_000) of the currency
 * stored alongside them, like image_logs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Cached running total of credit_transactions.amount; updated in
            // the same transaction as every ledger row. Signed: an actual cost
            // above its estimate may take it slightly below zero.
            $table->bigInteger('credit_balance')->default(0);
        });

        Schema::table('image_logs', function (Blueprint $table) {
            // Credits held back while this generation is being submitted or is
            // running (its maximum estimate). Zero once finished or released.
            $table->unsignedBigInteger('reserved_cost')->default(0)->after('actual_cost');
        });

        Schema::create('credit_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type'); // purchase | charge
            $table->bigInteger('amount'); // signed: + adds credit, - spends it
            $table->bigInteger('balance_after');
            $table->string('currency')->default(Currency::USD->value);
            $table->foreignId('image_log_id')->nullable()->constrained()->nullOnDelete();
            // Idempotency: purchase:{client key}, charge:{generation reference}.
            $table->string('reference')->unique();
            $table->string('description')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_transactions');

        Schema::table('image_logs', function (Blueprint $table) {
            $table->dropColumn('reserved_cost');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('credit_balance');
        });
    }
};
