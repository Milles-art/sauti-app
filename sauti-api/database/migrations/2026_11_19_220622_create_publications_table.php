<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('saved_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('collection_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('note')->nullable();
            $table->string('source_url', 2048);
            $table->string('platform');
            $table->string('creator');
            $table->string('license', 40)->nullable();
            $table->string('share_policy', 20)->default('credit');
            // A re-share points at the first publication so credit survives.
            $table->foreignId('original_publication_id')->nullable()->constrained('publications')->nullOnDelete();
            $table->boolean('hidden')->default(false);
            $table->text('hidden_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publications');
    }
};
