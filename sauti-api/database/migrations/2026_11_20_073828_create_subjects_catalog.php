<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Subject → genre taxonomy. A null parent is a genre (Science, ...);
        // children are subjects.
        if (! Schema::hasTable('subjects')) {
            Schema::create('subjects', function (Blueprint $table) {
                $table->id();
                $table->string('name', 80);
                $table->string('slug', 80)->unique();
                $table->text('description')->nullable();
                $table->foreignId('parent_id')->nullable()->constrained('subjects')->cascadeOnDelete();
                $table->string('icon', 30)->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        // Catalog metadata lives beside saved_items rather than inside it:
        // adding constrained columns to saved_items makes SQLite rebuild the
        // table, which drops the FTS sync triggers. A side table avoids that.
        if (! Schema::hasTable('catalog_items')) {
            Schema::create('catalog_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('saved_item_id')->constrained()->cascadeOnDelete();
                $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
                $table->string('reading_mode', 20)->default('download');
                $table->string('reader_url', 2048)->nullable();
                $table->text('catalog_excerpt')->nullable();
                $table->timestamps();

                $table->unique('saved_item_id');
            });
        }

        // Plain column (no FK): SQLite can add it without rebuilding the table.
        if (! Schema::hasColumn('learning_paths', 'subject_id')) {
            Schema::table('learning_paths', function (Blueprint $table) {
                $table->unsignedBigInteger('subject_id')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('learning_paths', function (Blueprint $table) {
            $table->dropColumn('subject_id');
        });
        Schema::dropIfExists('catalog_items');
        Schema::dropIfExists('subjects');
    }
};
