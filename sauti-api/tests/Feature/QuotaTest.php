<?php

namespace Tests\Feature;

use App\Models\MediaObject;
use App\Models\SavedItem;
use App\Models\User;
use App\Services\QuotaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class QuotaTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Http::swap(new Factory);
        Process::fake(fn () => Process::result(exitCode: 1));
    }

    private function serve(string $url, string $mime, string $body): void
    {
        Http::swap(new Factory);
        Http::fake(fn (Request $request) => $request->method() === 'HEAD'
            ? Http::response('', 200)
            : Http::response($body, 200, ['Content-Type' => $mime]));
    }

    private function save(User $user, string $url, string $kind = 'image'): SavedItem
    {
        $id = $this->actingAs($user, 'sanctum')->postJson('/api/saves', [
            'url' => $url, 'title' => 'Item', 'kind' => $kind, 'source_type' => 'captured',
        ])->json('item.id');

        return SavedItem::findOrFail($id);
    }

    public function test_usage_starts_at_zero(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')->getJson('/api/saves/usage')
            ->assertOk()
            ->assertJsonPath('used', 0)
            ->assertJsonPath('limit', QuotaService::LIMIT_BYTES)
            ->assertJsonPath('remaining', QuotaService::LIMIT_BYTES);
    }

    public function test_usage_counts_stored_cloud_files(): void
    {
        $user = User::factory()->create();
        $this->serve('https://img.example.test/a.png', 'image/png', base64_decode(self::PNG));
        $item = $this->save($user, 'https://img.example.test/a.png');

        $this->assertSame('ready', $item->status);
        $this->assertGreaterThan(0, $item->size_bytes);

        $this->actingAs($user, 'sanctum')->getJson('/api/saves/usage')
            ->assertOk()
            ->assertJsonPath('used', $item->size_bytes);
    }

    public function test_guests_cannot_read_usage(): void
    {
        $this->getJson('/api/saves/usage')->assertUnauthorized();
    }

    public function test_at_the_cap_the_file_is_skipped_but_credit_and_text_are_kept(): void
    {
        $user = User::factory()->create();

        // Fill the user's quota with an object that is larger than a new image.
        $big = MediaObject::create([
            'sha256' => str_repeat('a', 64),
            'path' => 'cloud/big.pdf',
            'bytes' => QuotaService::LIMIT_BYTES,
            'mime' => 'application/pdf',
            'state' => 'cloud',
        ]);
        SavedItem::create([
            'user_id' => $user->id,
            'url' => 'https://old.example.test/big.pdf',
            'title' => 'Old PDF',
            'kind' => 'pdf',
            'source_type' => 'captured',
            'status' => 'ready',
            'media_object_id' => $big->id,
            'size_bytes' => $big->bytes,
        ]);

        $this->serve('https://img.example.test/new.png', 'image/png', base64_decode(self::PNG));
        $item = $this->save($user, 'https://img.example.test/new.png');

        $this->assertSame('quota', $item->status);
        $this->assertNull($item->media_object_id);
        $this->assertStringContainsString('storage is full', (string) $item->failure_reason);
        $this->assertSame('captured', $item->source_type);
        $this->assertSame('img.example.test', $item->platform);
    }

    public function test_the_same_file_does_not_consume_extra_quota(): void
    {
        $user = User::factory()->create();

        $this->serve('https://img.example.test/one.png', 'image/png', base64_decode(self::PNG));
        $first = $this->save($user, 'https://img.example.test/one.png');

        $this->serve('https://img.example.test/two.png', 'image/png', base64_decode(self::PNG));
        $second = $this->save($user, 'https://img.example.test/two.png');

        $this->assertSame($first->media_object_id, $second->media_object_id);
        $this->actingAs($user, 'sanctum')->getJson('/api/saves/usage')
            ->assertJsonPath('used', $first->size_bytes);
    }

    public function test_a_different_user_is_charged_separately(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();

        $this->serve('https://img.example.test/one.png', 'image/png', base64_decode(self::PNG));
        $this->save($first, 'https://img.example.test/one.png');
        $this->serve('https://img.example.test/one.png', 'image/png', base64_decode(self::PNG));
        $this->save($second, 'https://img.example.test/one.png');

        $this->actingAs($first, 'sanctum')->getJson('/api/saves/usage')->assertJsonPath('used', strlen(base64_decode(self::PNG)));
        $this->actingAs($second, 'sanctum')->getJson('/api/saves/usage')->assertJsonPath('used', strlen(base64_decode(self::PNG)));
        $this->assertSame(1, MediaObject::count());
    }

    public function test_removing_an_item_frees_its_quota(): void
    {
        $user = User::factory()->create();
        $this->serve('https://img.example.test/one.png', 'image/png', base64_decode(self::PNG));
        $item = $this->save($user, 'https://img.example.test/one.png');

        $this->actingAs($user, 'sanctum')->deleteJson("/api/saves/{$item->id}")->assertOk();

        $this->actingAs($user, 'sanctum')->getJson('/api/saves/usage')->assertJsonPath('used', 0);
    }
}
