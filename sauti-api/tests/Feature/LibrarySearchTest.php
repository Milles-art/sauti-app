<?php

namespace Tests\Feature;

use App\Models\Collection;
use App\Models\SavedItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LibrarySearchTest extends TestCase
{
    use RefreshDatabase;

    private function save(User $user, array $fields = []): SavedItem
    {
        return SavedItem::create(array_merge([
            'user_id' => $user->id,
            'url' => 'https://ex.example.test/'.uniqid(),
            'title' => 'A lecture about hashing',
            'creator' => 'MIT OpenCourseWare',
            'platform' => 'YouTube',
            'kind' => 'video',
            'source_type' => 'captured',
            'status' => 'ready',
        ], $fields));
    }

    public function test_search_requires_auth(): void
    {
        $this->getJson('/api/saves/search?q=hashing')->assertUnauthorized();
        $this->actingAs(User::factory()->create(), 'sanctum')->getJson('/api/saves/search')->assertUnprocessable();
    }

    public function test_a_title_match_is_found(): void
    {
        $user = User::factory()->create();
        $item = $this->save($user, ['title' => 'Binary search trees explained']);
        $this->save($user, ['title' => 'Unrelated cooking video']);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/saves/search?q=binary%20trees');

        $response->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $item->id);
        $this->assertStringContainsString('Binary search', (string) $response->json('items.0.snippet'));
    }

    public function test_a_sentence_spoken_in_a_video_is_searchable(): void
    {
        $user = User::factory()->create();
        $item = $this->save($user, [
            'title' => 'Lecture 1',
            'transcript' => 'Today we discuss Bayes theorem and how prior belief affects the posterior probability.',
        ]);

        $this->actingAs($user, 'sanctum')->getJson('/api/saves/search?q=posterior%20probability')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $item->id);
    }

    public function test_text_inside_a_pdf_is_searchable(): void
    {
        $user = User::factory()->create();
        $item = $this->save($user, [
            'kind' => 'pdf',
            'title' => 'notes',
            'body_text' => 'Open addressing uses linear probing to resolve collisions in a hash table.',
        ]);

        $this->actingAs($user, 'sanctum')->getJson('/api/saves/search?q=linear%20probing')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $item->id);
    }

    public function test_search_is_limited_to_the_callers_library(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->save($user, ['title' => 'Public speaking tips']);
        $this->save($other, ['title' => 'Public speaking for lawyers']);

        $this->actingAs($user, 'sanctum')->getJson('/api/saves/search?q=public%20speaking')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.creator', 'MIT OpenCourseWare');
    }

    public function test_a_collection_name_is_searchable_and_updates_on_rename(): void
    {
        $user = User::factory()->create();
        $collection = Collection::create(['user_id' => $user->id, 'name' => 'Marine Biology']);
        $item = $this->save($user, ['title' => 'Coral reefs', 'collection_id' => $collection->id]);

        $this->actingAs($user, 'sanctum')->getJson('/api/saves/search?q=marine')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $item->id);

        $collection->update(['name' => 'Ocean Studies']);

        $this->actingAs($user, 'sanctum')->getJson('/api/saves/search?q=marine')->assertJsonCount(0, 'items');
        $this->actingAs($user, 'sanctum')->getJson('/api/saves/search?q=ocean')->assertJsonCount(1, 'items');
    }

    public function test_fts_operators_in_user_input_do_not_break_the_query(): void
    {
        $user = User::factory()->create();
        $this->save($user, ['title' => 'A quiet lecture about rivers']);

        foreach (['OR OR OR', 'NEAR/5', '"unclosed', 'a AND', '* OR *'] as $query) {
            $this->actingAs($user, 'sanctum')->getJson('/api/saves/search?q='.urlencode($query))
                ->assertOk()
                ->assertJsonCount(0, 'items');
        }
    }

    public function test_removing_an_item_removes_it_from_the_index(): void
    {
        $user = User::factory()->create();
        $item = $this->save($user, ['title' => 'Zebra migrations']);

        $this->actingAs($user, 'sanctum')->getJson('/api/saves/search?q=zebra')->assertJsonCount(1, 'items');

        $item->delete();

        $this->actingAs($user, 'sanctum')->getJson('/api/saves/search?q=zebra')->assertJsonCount(0, 'items');
    }

    public function test_a_new_item_is_searchable_immediately(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum')->postJson('/api/saves', [
            'url' => 'https://ex.example.test/new',
            'title' => 'Quantum entanglement basics',
            'kind' => 'article',
            'source_type' => 'captured',
        ]);

        $this->actingAs($user, 'sanctum')->getJson('/api/saves/search?q=entanglement')
            ->assertOk()
            ->assertJsonCount(1, 'items');
    }

    public function test_search_returns_a_snippet_from_the_matching_text(): void
    {
        $user = User::factory()->create();
        $this->save($user, [
            'title' => 'Talk',
            'transcript' => 'We begin with photosynthesis. The chlorophyll absorbs light and the plant produces glucose from carbon dioxide and water.',
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/saves/search?q=chlorophyll');

        $response->assertOk()->assertJsonPath('items.0.id', $this->saveId($user));
        $this->assertStringContainsString('chlorophyll', strtolower((string) $response->json('items.0.snippet')));
    }

    private function saveId(User $user): int
    {
        return (int) SavedItem::where('user_id', $user->id)->first()->id;
    }
}
