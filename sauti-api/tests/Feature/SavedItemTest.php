<?php

namespace Tests\Feature;

use App\Models\SavedItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SavedItemTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'url' => 'https://www.youtube.com/watch?v=abc123',
            'title' => 'Algorithms and computation, lecture 1',
            'creator' => 'MIT OpenCourseWare',
            'platform' => 'YouTube',
            'kind' => 'video',
            'source_type' => 'captured',
            'collection' => 'Computer science',
        ], $overrides);
    }

    public function test_guests_cannot_use_the_library(): void
    {
        $this->getJson('/api/saves')->assertUnauthorized();
        $this->postJson('/api/saves', $this->payload())->assertUnauthorized();
    }

    public function test_saving_creates_an_item_with_its_provenance(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/saves', $this->payload())
            ->assertCreated()
            ->assertJsonPath('duplicate', false)
            ->assertJsonPath('item.sourceType', 'captured')
            ->assertJsonPath('item.creator', 'MIT OpenCourseWare')
            ->assertJsonPath('item.platform', 'YouTube');

        $this->assertDatabaseHas('saved_items', ['user_id' => $user->id, 'kind' => 'video']);
    }

    public function test_saving_the_same_url_twice_keeps_one_item(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')->postJson('/api/saves', $this->payload())->assertCreated();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/saves', $this->payload(['title' => 'Different title']))
            ->assertOk()
            ->assertJsonPath('duplicate', true);

        $this->assertSame(1, SavedItem::where('user_id', $user->id)->count());
        $this->assertDatabaseHas('saved_items', ['title' => 'Algorithms and computation, lecture 1']);
    }

    public function test_the_same_url_can_be_saved_by_two_users(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();

        $this->actingAs($first, 'sanctum')->postJson('/api/saves', $this->payload())->assertCreated();
        $this->actingAs($second, 'sanctum')->postJson('/api/saves', $this->payload())->assertCreated();

        $this->assertSame(2, SavedItem::count());
    }

    public function test_the_library_lists_only_the_callers_items(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user, 'sanctum')->postJson('/api/saves', $this->payload());
        $this->actingAs($other, 'sanctum')->postJson('/api/saves', $this->payload(['url' => 'https://example.org/x']));

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/saves')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.url', 'https://www.youtube.com/watch?v=abc123');
    }

    public function test_invalid_provenance_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/saves', $this->payload(['source_type' => 'stolen', 'kind' => 'film', 'url' => 'javascript:alert(1)']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['source_type', 'kind', 'url']);
    }

    public function test_users_cannot_remove_each_others_items(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $id = $this->actingAs($owner, 'sanctum')
            ->postJson('/api/saves', $this->payload())
            ->json('item.id');

        $this->actingAs($intruder, 'sanctum')->deleteJson("/api/saves/{$id}")->assertNotFound();
        $this->assertDatabaseHas('saved_items', ['id' => $id]);

        $this->actingAs($owner, 'sanctum')->deleteJson("/api/saves/{$id}")->assertOk();
        $this->assertDatabaseMissing('saved_items', ['id' => $id]);
    }
}
