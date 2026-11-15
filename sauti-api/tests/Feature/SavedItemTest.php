<?php

namespace Tests\Feature;

use App\Jobs\IngestSavedItem;
use App\Models\Post;
use App\Models\SavedItem;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\FakesMediaTools;
use Tests\TestCase;

class SavedItemTest extends TestCase
{
    use FakesMediaTools;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->fakeMediaTools($this->ytdlpJson());
        $this->fakeHttp([]);
    }

    /**
     * Stubs are matched in order, so the specific ones go first and the
     * catch-all (every other URL answers 200) goes last.
     *
     * @param  array<string, mixed>  $stubs
     */
    private function fakeHttp(array $stubs): void
    {
        Http::swap(new Factory);
        Http::fake([...$stubs, '*' => Http::response('', 200)]);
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
            ->assertJsonPath('item.sourceType', 'captured');

        // The creator comes from the source read in the job, not the request.
        $this->assertDatabaseHas('saved_items', [
            'user_id' => $user->id,
            'kind' => 'video',
            'creator' => 'MIT OpenCourseWare',
            'platform' => 'YouTube',
        ]);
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

        $this->seed(DatabaseSeeder::class);
        $post = Post::firstOrFail();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/saves', ['post_id' => $post->id])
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

    public function test_a_redirect_to_an_internal_address_is_refused_before_download(): void
    {
        $this->fakeHttp(['https://short.example.test/*' => Http::response('', 302, ['Location' => 'http://127.0.0.1:8001/api/user'])]);
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/saves', $this->payload(['url' => 'https://short.example.test/abc']))
            ->assertCreated();

        $this->assertSame('failed', SavedItem::first()->status);
        $this->assertStringContainsString('not a public web link', SavedItem::first()->failure_reason);
        Process::assertNothingRan();
    }

    public function test_a_public_redirect_is_followed_and_the_final_url_is_downloaded(): void
    {
        $this->fakeHttp([
            'https://short.example.test/abc' => Http::response('', 301, ['Location' => '/watch?v=abc123']),
        ]);
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/saves', $this->payload(['url' => 'https://short.example.test/abc']))
            ->assertCreated();

        $this->assertSame('ready', SavedItem::first()->status);
        Process::assertRan(fn ($process) => in_array('https://short.example.test/watch?v=abc123', $process->command, true));
    }

    public function test_a_redirect_loop_fails_safely(): void
    {
        $this->fakeHttp(['https://loop.example.test/*' => Http::response('', 302, ['Location' => 'https://loop.example.test/again'])]);
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/saves', $this->payload(['url' => 'https://loop.example.test/start']))
            ->assertCreated();

        $this->assertSame('failed', SavedItem::first()->status);
        $this->assertStringContainsString('too many times', SavedItem::first()->failure_reason);
        Process::assertNothingRan();
    }

    public function test_a_post_is_saved_with_credit_from_the_database_not_the_client(): void
    {
        $this->seed(DatabaseSeeder::class);
        $post = Post::with('author')->firstOrFail();
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/saves', [
                'post_id' => $post->id,
                'url' => 'https://evil.example.test/forged',
                'title' => 'Forged title',
                'creator' => 'Someone Else',
                'platform' => 'YouTube',
                'source_type' => 'captured',
                'kind' => 'video',
            ])
            ->assertCreated()
            ->assertJsonPath('item.status', 'ready')
            ->assertJsonPath('item.creator', $post->author->name)
            ->assertJsonPath('item.platform', 'Skill-Up')
            ->assertJsonPath('item.sourceType', 'provided')
            ->assertJsonPath('item.url', rtrim(config('app.public_url'), '/').'/post/'.$post->id);

        $this->assertDatabaseMissing('saved_items', ['url' => 'https://evil.example.test/forged']);
        Process::assertNothingRan();
    }

    public function test_saving_a_post_twice_from_different_hosts_is_one_item(): void
    {
        $this->seed(DatabaseSeeder::class);
        $post = Post::firstOrFail();
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')->postJson('/api/saves', ['post_id' => $post->id])->assertCreated();
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/saves', ['post_id' => $post->id, 'url' => 'http://192.168.1.9:5190/post/'.$post->id])
            ->assertOk()
            ->assertJsonPath('duplicate', true);

        $this->assertSame(1, SavedItem::where('user_id', $user->id)->count());
    }

    public function test_an_unknown_post_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/saves', ['post_id' => 'does-not-exist'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['post_id']);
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
