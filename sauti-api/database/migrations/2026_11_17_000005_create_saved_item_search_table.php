<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            // Standalone FTS5 table keyed by rowid = saved_items.id. Triggers
            // keep it in sync, so no application code has to remember to index.
            DB::statement('DROP TRIGGER IF EXISTS collections_au');
            DB::statement('DROP TRIGGER IF EXISTS saved_items_ad');
            DB::statement('DROP TRIGGER IF EXISTS saved_items_au');
            DB::statement('DROP TRIGGER IF EXISTS saved_items_ai');
            DB::statement('DROP TABLE IF EXISTS saved_item_search');

            DB::statement(<<<'SQL'
                CREATE VIRTUAL TABLE saved_item_search USING fts5(
                    title, creator, platform, collection_name, excerpt, body_text, transcript,
                    tokenize='unicode61 remove_diacritics 2'
                )
            SQL);

            DB::statement(<<<'SQL'
                CREATE TRIGGER saved_items_ai AFTER INSERT ON saved_items BEGIN
                    INSERT INTO saved_item_search(rowid, title, creator, platform, collection_name, excerpt, body_text, transcript)
                    VALUES (new.id, new.title, new.creator, new.platform,
                        (SELECT name FROM collections WHERE id = new.collection_id),
                        new.excerpt, new.body_text, new.transcript);
                END
            SQL);

            DB::statement(<<<'SQL'
                CREATE TRIGGER saved_items_au AFTER UPDATE ON saved_items BEGIN
                    DELETE FROM saved_item_search WHERE rowid = old.id;
                    INSERT INTO saved_item_search(rowid, title, creator, platform, collection_name, excerpt, body_text, transcript)
                    VALUES (new.id, new.title, new.creator, new.platform,
                        (SELECT name FROM collections WHERE id = new.collection_id),
                        new.excerpt, new.body_text, new.transcript);
                END
            SQL);

            DB::statement(<<<'SQL'
                CREATE TRIGGER saved_items_ad AFTER DELETE ON saved_items BEGIN
                    DELETE FROM saved_item_search WHERE rowid = old.id;
                END
            SQL);

            DB::statement(<<<'SQL'
                CREATE TRIGGER collections_au AFTER UPDATE OF name ON collections BEGIN
                    UPDATE saved_item_search
                    SET collection_name = new.name
                    WHERE rowid IN (SELECT id FROM saved_items WHERE collection_id = new.id);
                END
            SQL);

            DB::statement(<<<'SQL'
                INSERT INTO saved_item_search(rowid, title, creator, platform, collection_name, excerpt, body_text, transcript)
                SELECT s.id, s.title, s.creator, s.platform,
                    (SELECT name FROM collections WHERE id = s.collection_id),
                    s.excerpt, s.body_text, s.transcript
                FROM saved_items s
            SQL);

            return;
        }

        Schema::create('saved_item_search', function ($table) {
            $table->unsignedBigInteger('saved_item_id')->primary();
            $table->text('title')->nullable();
            $table->text('creator')->nullable();
            $table->text('platform')->nullable();
            $table->text('collection_name')->nullable();
            $table->longText('excerpt')->nullable();
            $table->longText('body_text')->nullable();
            $table->longText('transcript')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::statement('DROP TRIGGER IF EXISTS collections_au');
            DB::statement('DROP TRIGGER IF EXISTS saved_items_ad');
            DB::statement('DROP TRIGGER IF EXISTS saved_items_au');
            DB::statement('DROP TRIGGER IF EXISTS saved_items_ai');
            DB::statement('DROP TABLE IF EXISTS saved_item_search');

            return;
        }

        Schema::dropIfExists('saved_item_search');
    }
};
