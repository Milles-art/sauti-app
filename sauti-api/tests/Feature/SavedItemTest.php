<?php

namespace Tests\Feature;

use App\Jobs\IngestSavedItem;
use App\Models\SavedItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SavedItemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Process::fake(['*' => Process::result(output: $this->ytdlpJson())]);
    }

    private function ytdlpJson(array $overrides = []): string
    {
        return json_encode(array_merge([
            'title' => 'Me at the zoo',
            'uploader' => 'MIT OpenCourseWare',
            'extractor_key' => 'Youtube',
            'duration' => 19.4,
            'thumbnail' => 'https://i.ytimg.com/vi/abc123/hqdefault.jpg',
        ], $overrides));
    }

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

    public function test_a_saved_link_is_read_and_becomes_ready(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/saves', $this->payload())
            ->assertCreated()
            ->assertJsonPath('item.status', 'queued');

        $this->assertDatabaseHas('saved_items', [
            'user_id' => $user->id,
            'status' => 'ready',
            'platform' => 'YouTube',
            'duration_seconds' => 19,
        ]);
        $this->assertNotNull(SavedItem::first()->fetched_at);
    }

    public function test_a_failed_read_is_reported_without_raw_tool_output(): void
    {
        Process::fake(['*' => Process::result(output: '', errorOutput: 'ERROR: Private video. Sign in to view', exitCode: 1)]);
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/saves', $this->payload())
            ->assertCreated();

        $item = SavedItem::first();
        $this->assertSame('failed', $item->status);
        $this->assertSame('link', $item->source_type);
        $this->assertSame('Could not read this link. It may be private, removed, or not supported yet.', $item->failure_reason);
        $this->assertStringNotContainsString('Sign in', $item->failure_reason);
    }

    public function test_links_are_queued_and_posts_are_not(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/saves', $this->payload())
            ->assertJsonPath('item.status', 'queued');
        Queue::assertPushed(IngestSavedItem::class, 1);
        $this->assertDatabaseHas('saved_items', ['status' => 'queued']);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/saves', $this->payload([
                'url' => 'https://www.skill-up.test/post/abc',
                'kind' => 'post',
                'source_type' => 'provided',
                'post_id' => 'abc',
            ]))
            ->assertJsonPath('item.status', 'ready');
        Queue::assertPushed(IngestSavedItem::class, 1);
    }

    public function test_private_and_loopback_addresses_are_refused_before_any_fetch(): void
    {
        $user = User::factory()->create();

        foreach (['http://127.0.0.1:8001/api/user', 'http://localhost/admin', 'http://10.0.0.5/x'] as $url) {
            $this->actingAs($user, 'sanctum')
                ->postJson('/api/saves', $this->payload(['url' => $url]))
                ->assertCreated();
        }

        Process::assertNothingRan();
        $this->assertSame(3, SavedItem::where('status', 'failed')->count());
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
