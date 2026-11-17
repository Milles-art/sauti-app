<?php

namespace Tests\Feature;

use App\Models\MediaObject;
use App\Models\SavedItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\FakesMediaTools;
use Tests\TestCase;

class MediaDeliveryTest extends TestCase
{
    use FakesMediaTools;
    use RefreshDatabase;

    private const METADATA = [
        'title' => 'Me at the zoo',
        'uploader' => 'jawed',
        'extractor_key' => 'Youtube',
        'duration' => 19.4,
        'thumbnail' => 'https://i.ytimg.com/vi/abc/hq.jpg',
    ];

    private const URL = 'https://www.youtube.com/watch?v=jNQXAC9IVRw';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Http::swap(new Factory);
        Http::fake(['*' => Http::response('', 200)]);
        $this->fakeMediaTools(json_encode(self::METADATA));
    }

    private function saveVideo(User $user, string $url = self::URL): SavedItem
    {
        $response = $this->actingAs($user, 'sanctum')->postJson('/api/saves', [
            'url' => $url,
            'title' => 'Me at the zoo',
            'kind' => 'video',
            'source_type' => 'captured',
        ])->assertCreated();

        return SavedItem::findOrFail($response->json('item.id'));
    }

    private function stagedPath(SavedItem $item): string
    {
        return Storage::disk('local')->path($item->mediaObject->path);
    }

    public function test_the_owner_downloads_the_staged_file(): void
    {
        $user = User::factory()->create();
        $item = $this->saveVideo($user);

        $this->actingAs($user, 'sanctum')
            ->get("/api/saves/{$item->id}/media")
            ->assertOk()
            ->assertHeader('Content-Type', 'video/mp4')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->assertSame(static::FAKE_VIDEO, file_get_contents($this->stagedPath($item)));
    }

    public function test_other_users_cannot_download(): void
    {
        $owner = User::factory()->create();
        $item = $this->saveVideo($owner);

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->getJson("/api/saves/{$item->id}/media")
            ->assertNotFound();
    }

    public function test_guests_cannot_download(): void
    {
        $owner = User::factory()->create();
        $item = $this->saveVideo($owner);
        $this->app['auth']->forgetGuards();

        $this->getJson("/api/saves/{$item->id}/media")->assertUnauthorized();
    }

    public function test_a_matching_confirmation_deletes_the_server_copy(): void
    {
        $user = User::factory()->create();
        $item = $this->saveVideo($user);
        $path = $this->stagedPath($item);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/saves/{$item->id}/media/received", ['bytes' => strlen(static::FAKE_VIDEO)])
            ->assertOk()
            ->assertJsonPath('delivered', true);

        $item->refresh();
        $this->assertNotNull($item->media_delivered_at);
        $this->assertSame('deleted', $item->mediaObject->state);
        $this->assertFileDoesNotExist($path);
    }

    public function test_a_size_mismatch_is_refused_and_the_file_is_kept(): void
    {
        $user = User::factory()->create();
        $item = $this->saveVideo($user);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/saves/{$item->id}/media/received", ['bytes' => 3])
            ->assertUnprocessable();

        $this->assertNull($item->fresh()->media_delivered_at);
        $this->assertFileExists($this->stagedPath($item));
    }

    public function test_a_shared_file_stays_until_every_owner_has_it(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $itemA = $this->saveVideo($first);
        $itemB = $this->saveVideo($second, 'https://youtu.be/jNQXAC9IVRw');

        $this->assertSame($itemA->media_object_id, $itemB->media_object_id);
        $path = $this->stagedPath($itemA);
        $bytes = strlen(static::FAKE_VIDEO);

        $this->actingAs($first, 'sanctum')
            ->postJson("/api/saves/{$itemA->id}/media/received", ['bytes' => $bytes])
            ->assertOk();

        $this->assertFileExists($path);
        $this->actingAs($second, 'sanctum')
            ->get("/api/saves/{$itemB->id}/media")
            ->assertOk();

        $this->actingAs($second, 'sanctum')
            ->postJson("/api/saves/{$itemB->id}/media/received", ['bytes' => $bytes])
            ->assertOk();

        $this->assertFileDoesNotExist($path);
    }

    public function test_confirming_twice_is_harmless(): void
    {
        $user = User::factory()->create();
        $item = $this->saveVideo($user);
        $bytes = strlen(static::FAKE_VIDEO);

        $this->actingAs($user, 'sanctum')->postJson("/api/saves/{$item->id}/media/received", ['bytes' => $bytes])->assertOk();

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/saves/{$item->id}/media/received", ['bytes' => $bytes])
            ->assertOk()
            ->assertJsonPath('alreadyConfirmed', true);
    }

    public function test_a_delivered_item_can_no_longer_be_downloaded(): void
    {
        $user = User::factory()->create();
        $item = $this->saveVideo($user);

        $this->actingAs($user, 'sanctum')->postJson("/api/saves/{$item->id}/media/received", ['bytes' => strlen(static::FAKE_VIDEO)]);

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/saves/{$item->id}/media")
            ->assertStatus(410);
    }

    public function test_the_api_reports_the_media_state(): void
    {
        $user = User::factory()->create();
        $item = $this->saveVideo($user);

        $this->actingAs($user, 'sanctum')->getJson('/api/saves')->assertJsonPath('items.0.mediaState', 'staged');

        $this->actingAs($user, 'sanctum')->postJson("/api/saves/{$item->id}/media/received", ['bytes' => strlen(static::FAKE_VIDEO)]);

        $this->actingAs($user, 'sanctum')->getJson('/api/saves')->assertJsonPath('items.0.mediaState', 'delivered');
    }

    public function test_saving_a_video_again_after_delivery_restages_it(): void
    {
        $first = User::factory()->create();
        $item = $this->saveVideo($first);
        $this->actingAs($first, 'sanctum')->postJson("/api/saves/{$item->id}/media/received", ['bytes' => strlen(static::FAKE_VIDEO)])->assertOk();
        $this->assertFileDoesNotExist($this->stagedPath($item));

        $second = User::factory()->create();
        $again = $this->saveVideo($second, 'https://youtu.be/jNQXAC9IVRw');

        $this->assertSame($item->media_object_id, $again->media_object_id);
        $this->assertFileExists($this->stagedPath($again));
        $this->assertSame('staged', $again->mediaObject->fresh()->state);
    }

    public function test_expired_undelivered_files_are_removed_and_their_items_go_back_to_no_file(): void
    {
        $user = User::factory()->create();
        $item = $this->saveVideo($user);
        $path = $this->stagedPath($item);

        $this->travel(25)->hours();
        $this->artisan('media:expire')->assertSuccessful();

        $this->assertFileDoesNotExist($path);
        $item->refresh();
        $this->assertNull($item->media_object_id);
        $this->assertNull($item->size_bytes);
        $this->assertSame(MediaObject::STATES[2], MediaObject::first()->state);
        $this->travelBack();
    }

    public function test_unexpired_files_are_kept_by_the_sweep(): void
    {
        $user = User::factory()->create();
        $item = $this->saveVideo($user);
        $path = $this->stagedPath($item);

        $this->travel(2)->hours();
        $this->artisan('media:expire')->assertSuccessful();

        $this->assertFileExists($path);
        $this->assertNotNull($item->fresh()->media_object_id);
        $this->travelBack();
    }
}
