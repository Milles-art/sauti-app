<?php

namespace Tests\Feature;

use App\Models\MediaObject;
use App\Models\SavedItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\FakesMediaTools;
use Tests\TestCase;

class MediaCaptureTest extends TestCase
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

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Http::swap(new Factory);
        Http::fake(['*' => Http::response('', 200)]);
        $this->fakeMediaTools(json_encode(self::METADATA));
    }

    private function save(array $overrides = []): SavedItem
    {
        $user = User::factory()->create();
        $response = $this->actingAs($user, 'sanctum')->postJson('/api/saves', array_merge([
            'url' => 'https://www.youtube.com/watch?v=jNQXAC9IVRw',
            'title' => 'Me at the zoo',
            'kind' => 'video',
            'source_type' => 'captured',
        ], $overrides));
        $response->assertCreated();

        return SavedItem::findOrFail($response->json('item.id'));
    }

    private function stagedFiles(): array
    {
        return glob(Storage::disk('local')->path('media-staging/*')) ?: [];
    }

    public function test_a_video_is_downloaded_normalised_and_staged_under_its_hash(): void
    {
        $item = $this->save();

        $this->assertSame('ready', $item->status);
        $this->assertNotNull($item->media_object_id);
        $this->assertSame(strlen(static::FAKE_VIDEO), $item->size_bytes);

        $media = MediaObject::findOrFail($item->media_object_id);
        $this->assertSame(hash('sha256', static::FAKE_VIDEO), $media->sha256);
        $this->assertSame('staged', $media->state);
        $this->assertSame('video/mp4', $media->mime);
        $this->assertNotNull($media->expires_at);
        $this->assertTrue(Storage::disk('local')->exists($media->path));
    }

    public function test_the_download_asks_for_1080p_or_lower_under_the_size_cap(): void
    {
        $this->save();

        Process::assertRan(function ($process) {
            $command = $process->command;

            return in_array('-f', $command, true)
                && str_contains($command[array_search('-f', $command, true) + 1], 'height<=1080')
                && in_array('--max-filesize', $command, true)
                && $command[array_search('--max-filesize', $command, true) + 1] === (string) config('services.media.max_bytes');
        });
    }

    public function test_conversion_produces_h264_aac_with_faststart(): void
    {
        $this->save();

        Process::assertRan(function ($process) {
            $command = $process->command;

            return basename($command[0]) === 'ffmpeg'
                && in_array('libx264', $command, true)
                && in_array('aac', $command, true)
                && in_array('+faststart', $command, true);
        });
    }

    public function test_two_links_to_the_same_file_share_one_stored_copy(): void
    {
        $first = $this->save(['url' => 'https://www.youtube.com/watch?v=aaaaaaaaaaa']);
        $second = $this->save(['url' => 'https://www.youtube.com/watch?v=bbbbbbbbbbb']);

        $this->assertSame($first->media_object_id, $second->media_object_id);
        $this->assertSame(1, MediaObject::count());
        $this->assertCount(1, $this->stagedFiles());
    }

    public function test_a_failed_download_falls_back_to_a_credited_link(): void
    {
        $this->fakeMediaTools(json_encode(self::METADATA), [
            'download' => Process::result(exitCode: 1, errorOutput: 'ERROR: Private video'),
        ]);

        $item = $this->save();

        $this->assertSame('failed', $item->status);
        $this->assertSame('link', $item->source_type);
        $this->assertNull($item->media_object_id);
        $this->assertSame('Could not download this video. It may be private, age-restricted, or too large.', $item->failure_reason);
        $this->assertSame(0, MediaObject::count());
    }

    public function test_a_failed_conversion_is_reported_without_raw_tool_output(): void
    {
        $this->fakeMediaTools(json_encode(self::METADATA), [
            'ffmpeg' => Process::result(exitCode: 1, errorOutput: 'Invalid data found when processing input'),
        ]);

        $item = $this->save();

        $this->assertSame('failed', $item->status);
        $this->assertSame('Could not prepare this video for your device.', $item->failure_reason);
        $this->assertStringNotContainsString('Invalid data', (string) $item->failure_reason);
    }

    public function test_a_video_over_the_size_cap_is_refused_and_nothing_is_kept(): void
    {
        config(['services.media.max_bytes' => 4]);

        $item = $this->save();

        $this->assertSame('failed', $item->status);
        $this->assertStringContainsString('too large', (string) $item->failure_reason);
        $this->assertSame(0, MediaObject::count());
        $this->assertSame([], $this->stagedFiles());
    }

    public function test_audio_is_captured_to_the_cloud(): void
    {
        $item = $this->save(['kind' => 'audio', 'url' => 'https://podcast.example.test/episode.mp3']);

        $this->assertSame('ready', $item->status);
        $this->assertNotNull($item->media_object_id);
        $this->assertSame('cloud', $item->mediaObject?->state);
        $this->assertSame(strlen(static::FAKE_VIDEO), $item->size_bytes);
        Process::assertRan(fn ($process) => in_array('-o', $process->command, true));
    }

    public function test_owner_can_read_media_from_the_configured_cloud_disk(): void
    {
        Storage::fake('public');
        config(['services.media.cloud_disk' => 'public']);
        $item = $this->save(['kind' => 'audio', 'url' => 'https://podcast.example.test/episode.mp3']);
        $url = "/api/saves/{$item->id}/media";

        $this->actingAs(User::factory()->create(), 'sanctum')->getJson($url)->assertNotFound();
        $this->actingAs($item->user, 'sanctum')->get($url)
            ->assertOk()->assertStreamedContent(static::FAKE_VIDEO);

        Storage::disk('public')->delete($item->mediaObject->path);
        $this->getJson($url)->assertGone();
    }

    public function test_a_video_saved_as_a_link_can_be_captured_on_retry(): void
    {
        $item = $this->save(['source_type' => 'link']);

        $this->assertSame('link_only', $item->status);
        $this->assertNull($item->media_object_id);

        $this->actingAs($item->user, 'sanctum')->postJson("/api/saves/{$item->id}/retry")
            ->assertOk()->assertJsonPath('item.status', 'ready')->assertJsonPath('item.mediaState', 'staged');
    }

    public function test_temporary_work_directories_are_removed(): void
    {
        $this->save();

        $this->assertSame([], glob(Storage::disk('local')->path('media-work/*')) ?: []);
    }

    public function test_the_api_reports_the_size_of_a_captured_video(): void
    {
        $user = User::factory()->create();

        $id = $this->actingAs($user, 'sanctum')
            ->postJson('/api/saves', [
                'url' => 'https://www.youtube.com/watch?v=jNQXAC9IVRw',
                'title' => 'Me at the zoo',
                'kind' => 'video',
                'source_type' => 'captured',
            ])
            ->json('item.id');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/saves')
            ->assertOk()
            ->assertJsonPath('items.0.id', $id)
            ->assertJsonPath('items.0.sizeBytes', strlen(static::FAKE_VIDEO));
    }
}
