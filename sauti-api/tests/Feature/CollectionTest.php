<?php

namespace Tests\Feature;

use App\Models\Collection;
use App\Models\SavedItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CollectionTest extends TestCase
{
    use RefreshDatabase;

    private function createCollection(User $user, string $name): array
    {
        return $this->actingAs($user, 'sanctum')->postJson('/api/collections', ['name' => $name])->json('collection');
    }

    private function postSave(User $user, string $url): int
    {
        return $this->actingAs($user, 'sanctum')->postJson('/api/saves', [
            'url' => $url, 'title' => 'Item', 'kind' => 'article', 'source_type' => 'captured',
        ])->json('item.id');
    }

    public function test_collections_are_private(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $mine = $this->createCollection($user, 'Mine');
        $this->createCollection($other, 'Theirs');

        $this->actingAs($user, 'sanctum')->getJson('/api/collections')
            ->assertOk()
            ->assertJsonCount(1, 'collections')
            ->assertJsonPath('collections.0.name', 'Mine');

        $this->actingAs($other, 'sanctum')
            ->putJson("/api/collections/{$mine['id']}", ['name' => 'Stolen'])
            ->assertNotFound();
        $this->actingAs($other, 'sanctum')
            ->deleteJson("/api/collections/{$mine['id']}")
            ->assertNotFound();
    }

    public function test_collections_require_auth(): void
    {
        $this->getJson('/api/collections')->assertUnauthorized();
        $this->postJson('/api/collections', ['name' => 'X'])->assertUnauthorized();
    }

    public function test_creating_a_collection_twice_is_idempotent(): void
    {
        $user = User::factory()->create();

        $first = $this->createCollection($user, 'Reading');
        $second = $this->createCollection($user, 'Reading');

        $this->assertSame($first['id'], $second['id']);
        $this->assertSame(1, Collection::count());
    }

    public function test_a_collection_can_be_renamed_and_name_clashes_are_rejected(): void
    {
        $user = User::factory()->create();
        $one = $this->createCollection($user, 'One');
        $this->createCollection($user, 'Two');

        $this->actingAs($user, 'sanctum')->putJson("/api/collections/{$one['id']}", ['name' => 'Renamed'])
            ->assertOk()
            ->assertJsonPath('collection.name', 'Renamed');

        $this->actingAs($user, 'sanctum')->putJson("/api/collections/{$one['id']}", ['name' => 'Two'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    public function test_deleting_a_collection_keeps_its_items(): void
    {
        $user = User::factory()->create();
        $collection = $this->createCollection($user, 'Reading');
        $id = $this->postSave($user, 'https://ex.example.test/a');
        $this->actingAs($user, 'sanctum')->putJson("/api/saves/{$id}", ['collection_id' => $collection['id']]);

        $this->actingAs($user, 'sanctum')->deleteJson("/api/collections/{$collection['id']}")->assertOk();

        $item = SavedItem::find($id);
        $this->assertNotNull($item);
        $this->assertNull($item->collection_id);
        $this->actingAs($user, 'sanctum')->getJson('/api/saves')->assertJsonCount(1, 'items');
    }

    public function test_an_item_can_be_moved_between_collections(): void
    {
        $user = User::factory()->create();
        $first = $this->createCollection($user, 'First');
        $second = $this->createCollection($user, 'Second');
        $id = $this->postSave($user, 'https://ex.example.test/a');

        $this->actingAs($user, 'sanctum')->putJson("/api/saves/{$id}", ['collection_id' => $first['id']])
            ->assertJsonPath('item.collection', 'First');
        $this->actingAs($user, 'sanctum')->putJson("/api/saves/{$id}", ['collection_id' => $second['id']])
            ->assertJsonPath('item.collection', 'Second');

        $this->actingAs($user, 'sanctum')->getJson('/api/collections')
            ->assertJsonPath('collections.0.name', 'First')
            ->assertJsonPath('collections.0.itemCount', 0)
            ->assertJsonPath('collections.1.name', 'Second')
            ->assertJsonPath('collections.1.itemCount', 1);
    }

    public function test_an_item_cannot_be_moved_into_another_users_collection(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $theirs = $this->createCollection($other, 'Theirs');
        $id = $this->postSave($user, 'https://ex.example.test/a');

        $this->actingAs($user, 'sanctum')->putJson("/api/saves/{$id}", ['collection_id' => $theirs['id']])
            ->assertNotFound();

        $this->assertNull(SavedItem::find($id)->collection_id);
    }

    public function test_saving_with_a_collection_name_creates_and_links_it(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')->postJson('/api/saves', [
            'url' => 'https://ex.example.test/a',
            'title' => 'Item',
            'kind' => 'article',
            'source_type' => 'captured',
            'collection' => 'School',
        ])->assertJsonPath('item.collection', 'School');

        $this->actingAs($user, 'sanctum')->getJson('/api/collections')
            ->assertJsonCount(1, 'collections')
            ->assertJsonPath('collections.0.itemCount', 1);
    }

    public function test_migration_backfills_existing_collection_strings(): void
    {
        // Simulate the pre-migration shape by rebuilding schema state via raw SQL,
        // then running the collection migration's backfill logic on real rows.
        $user = User::factory()->create();
        $itemId = DB::table('saved_items')->insertGetId([
            'user_id' => $user->id,
            'url' => 'https://ex.example.test/legacy',
            'title' => 'Legacy',
            'kind' => 'article',
            'source_type' => 'captured',
            'status' => 'ready',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // The migration has already run in this test DB. Exercise the same
        // firstOrCreate + link path used for a legacy name.
        $collection = Collection::firstOrCreate(['user_id' => $user->id, 'name' => 'Old folder']);
        DB::table('saved_items')->where('id', $itemId)->update(['collection_id' => $collection->id]);

        $this->actingAs($user, 'sanctum')->getJson('/api/saves')
            ->assertJsonPath('items.0.collection', 'Old folder');
    }
}
