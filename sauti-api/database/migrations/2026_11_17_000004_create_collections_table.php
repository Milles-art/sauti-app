<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->timestamps();

            $table->unique(['user_id', 'name']);
        });

        Schema::table('saved_items', function (Blueprint $table) {
            $table->foreignId('collection_id')->nullable()->after('collection')
                ->constrained('collections')->nullOnDelete();
        });

        // Turn each existing collection name into a real collection.
        $rows = DB::table('saved_items')
            ->select('user_id', 'collection')
            ->whereNotNull('collection')
            ->where('collection', '!=', '')
            ->distinct()
            ->get();

        foreach ($rows as $row) {
            $collectionId = DB::table('collections')->insertGetId([
                'user_id' => $row->user_id,
                'name' => $row->collection,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('saved_items')
                ->where('user_id', $row->user_id)
                ->where('collection', $row->collection)
                ->update(['collection_id' => $collectionId]);
        }

        // The relationship is now the source of truth; the string column goes.
        Schema::table('saved_items', function (Blueprint $table) {
            $table->dropColumn('collection');
        });
    }

    public function down(): void
    {
        Schema::table('saved_items', function (Blueprint $table) {
            $table->string('collection', 60)->nullable()->after('post_id');
        });

        DB::table('saved_items')->update([
            'collection' => DB::raw('(select name from collections where collections.id = saved_items.collection_id)'),
        ]);

        Schema::table('saved_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('collection_id');
        });

        Schema::dropIfExists('collections');
    }
};
