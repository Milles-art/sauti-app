<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per meaningful library event. Drives the capture-health and
        // retrieval KPIs from PRODUCT.md without a separate analytics service.
        Schema::create('library_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('saved_item_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('event', 30);
            $table->string('platform', 40)->nullable();
            $table->string('reason_code', 40)->nullable();
            $table->timestamps();

            $table->index(['event', 'created_at']);
            $table->index(['user_id', 'event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('library_events');
    }
};
