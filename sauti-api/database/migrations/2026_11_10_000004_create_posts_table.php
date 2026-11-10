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
        Schema::create('posts', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('handle');
            $table->timestamp('date');
            $table->string('category')->nullable();
            $table->text('body');
            $table->string('kind')->default('text');
            $table->string('title')->nullable();
            $table->json('tags')->nullable();
            $table->string('media')->nullable();
            $table->string('poster')->nullable();
            $table->unsignedBigInteger('likes')->default(0);
            $table->unsignedBigInteger('comments')->default(0);
            $table->unsignedBigInteger('reposts')->default(0);
            $table->json('source')->nullable();
            $table->timestamps();

            $table->index('handle');
            $table->index('category');
            $table->index('date');

            $table->foreign('handle')->references('handle')->on('authors')->cascadeOnDelete();
            $table->foreign('category')->references('name')->on('categories')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('posts');
    }
};
