<?php

use App\Enums\Currency;
use App\Enums\ImageProvider;
use App\Enums\ImageStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * All money columns are integer nanodollars (1 USD = 1_000_000_000).
 * Pixelforge reports costs with nine decimal places, so nanodollars hold
 * provider costs exactly and let us reconcile against GET /v1/usage.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('image_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('reference')->unique(); // our id; sent as Idempotency-Key and in metadata
            $table->string('image_tag')->nullable()->unique(); // the provider's generation id
            $table->string('provider')->default(ImageProvider::PIXEL_FORGE->value);
            $table->text('prompt');
            $table->string('size');
            $table->string('quality');
            $table->json('reference_url')->nullable();
            $table->string('status')->default(ImageStatus::PENDING->value)->index();

            // What we told the user before submitting (user price, including markup).
            $table->unsignedBigInteger('estimated_cost_min')->default(0);
            $table->unsignedBigInteger('estimated_cost')->default(0); // upper bound
            // Recorded once, when the generation reaches a terminal state.
            $table->unsignedBigInteger('provider_cost')->nullable(); // what Pixelforge charged us
            $table->unsignedBigInteger('actual_cost')->nullable(); // what we charged the user
            $table->string('currency')->default(Currency::USD->value);

            $table->json('usage')->nullable();
            $table->json('error')->nullable();
            $table->text('image')->nullable(); // signed provider URL
            $table->timestamp('image_expires_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable()->index();
            $table->timestamp('last_synced_at')->nullable();
            $table->json('meta')->nullable(); // provider-specific extras (e.g. rates)
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider');
            $table->string('event_id');
            $table->string('type');
            $table->string('generation_id')->nullable()->index();
            $table->json('payload');
            $table->timestamps();

            // The dedupe guarantee: one row per provider event, ever.
            $table->unique(['provider', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('image_logs');
    }
};
