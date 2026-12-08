<?php

use App\Enums\Currency;
use App\Enums\ImageStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('image_logs', function (Blueprint $table) {
            $table->id();
            $table->string('reference'); // shall be used as an idempotency key
            $table->string('image_tag')->nullable(); // the id returned by the image generation service
            $table->string('prompt');
            $table->string('size');
            $table->string('quality');
            $table->json('reference_url')->nullable();
            $table->unsignedBigInteger('estimated_cost')->nullable();
            $table->unsignedBigInteger('actual_cost')->nullable();
            $table->string('currency')->default(Currency::USD->value);
            $table->string('status')->default(ImageStatus::QUEUED->value);
            $table->string('image')->nullable(); // typically the generated URLs
            $table->json('meta')->nullable(); // any additional metadata
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('image_factories');
    }
};
