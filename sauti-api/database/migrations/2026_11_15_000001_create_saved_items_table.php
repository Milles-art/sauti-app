<?php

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
        Schema::create('saved_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('url', 2048);
            $table->string('title', 200);
            $table->string('creator', 120)->nullable();
            $table->string('platform', 60)->nullable();
            $table->string('kind', 20)->default('link');
            $table->string('source_type', 20)->default('link');
            $table->string('collection', 60)->nullable();
            $table->string('thumbnail', 2048)->nullable();
            $table->text('excerpt')->nullable();
            $table->text('note')->nullable();
            $table->string('post_id')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'url']);
            $table->index(['user_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('saved_items');
    }
};
