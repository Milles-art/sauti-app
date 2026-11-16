<?php

namespace Tests\Feature;

use App\Jobs\FetchTranscript;
use App\Models\SavedItem;
use App\Models\User;
use App\Services\SubtitleTranscripts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\FakesMediaTools;
use Tests\TestCase;

class TranscriptTest extends TestCase
{
    use FakesMediaTools;
    use RefreshDatabase;

    private const METADATA = [
        'title' => 'Lecture 1',
        'uploader' => 'MIT OpenCourseWare',
        'extractor_key' => 'Youtube',
        'duration' => 19.4,
        'thumbnail' => 'https://i.ytimg.com/vi/abc/hq.jpg',
    ];

    private const EXPECTED = 'So today we talk about algorithms and computation.';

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
            'title' => 'Lecture 1',
            'kind' => 'video',
            'source_type' => 'captured',
        ], $overrides));
        $response->assertCreated();

        return SavedItem::findOrFail($response->json('item.id'));
    }

    public function test_captions_become_searchable_plain_text(): void
    {
        $item = $this->save();

        $this->assertSame('ready', $item->status);
        $this->assertSame(self::EXPECTED, $item->transcript);
        $this->assertSame('en', $item->transcript_language);
    }

    public function test_the_caption_request_downloads_no_media(): void
    {
        $this->save();

        Process::assertRan(function ($process) {
            $command = $process->command;

            return in_array('--skip-download', $command, true)
                && in_array('--write-subs', $command, true)
                && ! in_array('--max-filesize', $command, true);
        });
    }

    public function test_a_video_without_captions_still_saves(): void
    {
        $this->fakeMediaTools(json_encode(self::METADATA), ['subtitles' => null]);

        $item = $this->save();

        $this->assertSame('ready', $item->status);
        $this->assertNotNull($item->media_object_id);
        $this->assertNull($item->transcript);
        $this->assertNull($item->transcript_language);
    }

    public function test_a_failed_caption_request_does_not_fail_the_save(): void
    {
        $this->fakeMediaTools(json_encode(self::METADATA), [
            'subtitles' => null,
            'subtitleFailure' => Process::result(exitCode: 1, errorOutput: 'HTTP Error 429'),
        ]);

        $item = $this->save();

        $this->assertSame('ready', $item->status);
        $this->assertNull($item->transcript);
    }

    public function test_a_rate_limited_caption_request_is_retried_later(): void
    {
        Queue::fake([FetchTranscript::class]);
        $this->fakeMediaTools(json_encode(self::METADATA), [
            'subtitles' => null,
            'subtitleFailure' => Process::result(exitCode: 1, errorOutput: 'HTTP Error 429'),
        ]);

        $item = $this->save();

        $this->assertNull($item->transcript);
        Queue::assertPushed(FetchTranscript::class, fn (FetchTranscript $job) => $job->savedItemId === $item->id && $job->attempt === 1);
    }

    public function test_a_retry_stores_the_captions_once_the_source_answers(): void
    {
        Queue::fake([FetchTranscript::class]);
        $this->fakeMediaTools(json_encode(self::METADATA), [
            'subtitles' => null,
            'subtitleFailure' => Process::result(exitCode: 1, errorOutput: 'HTTP Error 429'),
        ]);
        $item = $this->save();

        $this->fakeMediaTools(json_encode(self::METADATA));
        (new FetchTranscript($item->id, 1))->handle(app(SubtitleTranscripts::class));

        $item->refresh();
        $this->assertSame(self::EXPECTED, $item->transcript);
        $this->assertSame('en', $item->transcript_language);
    }

    public function test_retries_stop_after_the_last_attempt(): void
    {
        Queue::fake([FetchTranscript::class]);
        $this->fakeMediaTools(json_encode(self::METADATA), [
            'subtitles' => null,
            'subtitleFailure' => Process::result(exitCode: 1, errorOutput: 'HTTP Error 429'),
        ]);
        $item = $this->save();
        Queue::fake([FetchTranscript::class]);

        (new FetchTranscript($item->id, FetchTranscript::MAX_ATTEMPTS))->handle(app(SubtitleTranscripts::class));

        Queue::assertNotPushed(FetchTranscript::class);
        $this->assertNull($item->fresh()->transcript);
        $this->assertSame('ready', $item->fresh()->status);
    }

    public function test_a_source_without_captions_is_not_retried(): void
    {
        Queue::fake([FetchTranscript::class]);
        $this->fakeMediaTools(json_encode(self::METADATA), ['subtitles' => null]);

        $this->save();

        Queue::assertNotPushed(FetchTranscript::class);
    }

    public function test_an_English_track_is_kept_when_another_language_is_rate_limited(): void
    {
        $this->fakeMediaTools(json_encode(self::METADATA), [
            'subtitleFailure' => Process::result(exitCode: 1, errorOutput: 'Unable to download subtitles for en-de: HTTP Error 429'),
        ]);

        $item = $this->save();

        $this->assertSame(self::EXPECTED, $item->transcript);
        $this->assertSame('en', $item->transcript_language);
    }

    public function test_exact_English_is_preferred_over_regional_variants(): void
    {
        $dir = sys_get_temp_dir().'/subrank-'.uniqid();
        mkdir($dir);
        file_put_contents("$dir/sub.sw.vtt", "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\nJambo\n");
        file_put_contents("$dir/sub.en-en.vtt", "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\nRegional\n");
        file_put_contents("$dir/sub.en.vtt", "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\nExact\n");

        $ranked = (new \ReflectionMethod(SubtitleTranscripts::class, 'preferred'));
        $ranked->setAccessible(true);
        $pick = $ranked->invoke(new SubtitleTranscripts, glob("$dir/sub.*.vtt"));

        $this->assertStringEndsWith('sub.en.vtt', $pick);
        array_map('unlink', glob("$dir/*"));
        rmdir($dir);
    }

    public function test_audio_is_not_sent_to_the_caption_step(): void
    {
        $item = $this->save(['kind' => 'audio', 'url' => 'https://podcast.example.test/episode']);

        $this->assertSame('ready', $item->status);
        $this->assertNull($item->transcript);
        Process::assertNotRan(fn ($process) => in_array('--write-subs', $process->command, true));
    }

    public function test_the_api_returns_the_transcript_and_its_language(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')->postJson('/api/saves', [
            'url' => 'https://www.youtube.com/watch?v=jNQXAC9IVRw',
            'title' => 'Lecture 1',
            'kind' => 'video',
            'source_type' => 'captured',
        ])->assertCreated();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/saves')
            ->assertOk()
            ->assertJsonPath('items.0.transcript', self::EXPECTED)
            ->assertJsonPath('items.0.transcriptLanguage', 'en');
    }

    public function test_rolling_auto_captions_are_not_repeated(): void
    {
        $vtt = "WEBVTT\n\n"
            ."00:00:00.000 --> 00:00:02.000\nhello there\n\n"
            ."00:00:02.000 --> 00:00:04.000\nhello there friend\n\n"
            ."00:00:04.000 --> 00:00:06.000\nhello there friend\nhow are you\n";

        $this->assertSame('hello there friend how are you', SubtitleTranscripts::plainText($vtt));
    }

    public function test_html_entities_and_markup_are_cleaned(): void
    {
        $vtt = "WEBVTT\n\n00:00:00.000 --> 00:00:02.000\n<i>Tom &amp; Jerry</i> &lt;3\n";

        $this->assertSame('Tom & Jerry <3', SubtitleTranscripts::plainText($vtt));
    }

    public function test_a_very_long_transcript_is_capped(): void
    {
        $lines = [];
        for ($i = 0; $i < 30000; $i++) {
            $lines[] = "line number {$i} of a very long lecture";
        }
        $vtt = "WEBVTT\n\n".implode("\n", $lines)."\n";

        $this->fakeMediaTools(json_encode(self::METADATA), ['subtitles' => $vtt]);

        $item = $this->save();

        $this->assertSame(SubtitleTranscripts::MAX_CHARS, mb_strlen((string) $item->transcript));
    }
}
