<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\CommunityCategory;
use App\Models\CommunityMembership;
use App\Models\Export;
use App\Models\MediaObject;
use App\Models\SavedItem;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\FakesMediaTools;
use Tests\TestCase;

class LibraryExpansionTest extends TestCase
{
    use FakesMediaTools;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::swap(new Factory);
        Http::fake(['*' => Http::response('', 200)]);
        $this->fakeMediaTools(json_encode([
            'title' => 'Source title',
            'uploader' => 'Original Creator',
            'extractor_key' => 'Youtube',
            'duration' => 120,
            'thumbnail' => 'https://i.ytimg.com/vi/abc/hqdefault.jpg',
            'license' => 'CC BY',
        ]) ?: '{}');
    }

    private function save(array $overrides = []): SavedItem
    {
        $user = User::factory()->create();
        $response = $this->actingAs($user, 'sanctum')->postJson('/api/saves', array_merge([
            'url' => 'https://www.youtube.com/watch?v=abc123',
            'title' => 'My saved lecture',
            'kind' => 'video',
            'source_type' => 'captured',
        ], $overrides))->assertCreated();

        return SavedItem::findOrFail($response->json('item.id'));
    }

    public function test_tags_can_be_attached_and_listed_per_user(): void
    {
        $item = $this->save(['tags' => ['biology', 'lecture']]);

        $this->assertSame(['biology', 'lecture'], $item->tags()->pluck('name')->sort()->values()->all());

        $this->actingAs($item->user, 'sanctum')
            ->putJson("/api/saves/{$item->id}/tags", ['tags' => ['cells']])
            ->assertOk()
            ->assertJsonPath('item.tags.0', 'cells');

        $this->actingAs($item->user, 'sanctum')
            ->getJson('/api/tags')
            ->assertOk()
            ->assertJsonPath('tags.0.name', 'cells');

        $this->assertSame(1, Tag::count());
    }

    public function test_a_tag_cannot_be_edited_by_another_user(): void
    {
        $item = $this->save(['tags' => ['private']]);
        $other = User::factory()->create();

        $this->actingAs($other, 'sanctum')
            ->putJson("/api/saves/{$item->id}/tags", ['tags' => ['stolen']])
            ->assertNotFound();
    }

    public function test_source_license_and_credit_are_stored_from_the_source(): void
    {
        $item = $this->save();

        $this->assertSame('CC BY', $item->license);
        $this->assertSame('Original Creator', $item->creator);
        $this->assertTrue($item->provenance_verified);
        $this->assertNotNull($item->captured_at);
    }

    public function test_audio_only_quality_keeps_a_small_cloud_file(): void
    {
        $item = $this->save([
            'kind' => 'video',
            'quality' => 'audio_only',
        ]);

        $this->assertSame('ready', $item->status);
        $this->assertSame('audio', $item->kind);
        $this->assertSame('cloud', $item->mediaObject?->state);
        $this->assertSame(strlen(self::FAKE_VIDEO), $item->size_bytes);
    }

    public function test_an_invalid_quality_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')->postJson('/api/saves', [
            'url' => 'https://www.youtube.com/watch?v=abc123',
            'title' => 'My saved lecture',
            'kind' => 'video',
            'source_type' => 'captured',
            'quality' => '4k',
        ])->assertUnprocessable()->assertJsonValidationErrors('quality');
    }

    public function test_export_builds_a_manifest_archive(): void
    {
        $item = $this->save();
        $media = $item->mediaObject;
        Storage::disk('local')->put($media->path, self::FAKE_VIDEO);

        $response = $this->actingAs($item->user, 'sanctum')->postJson('/api/exports')->assertStatus(202);
        $id = $response->json('export.id');

        $status = $this->actingAs($item->user, 'sanctum')->getJson("/api/exports/{$id}")->assertOk();
        $this->assertSame('ready', $status->json('export.status'));

        $download = $this->actingAs($item->user, 'sanctum')->get("/api/exports/{$id}/download")->assertOk();
        $this->assertTrue(Storage::disk('local')->exists(Export::findOrFail($id)->path));
    }

    public function test_publishing_copies_provenance_from_the_saved_item(): void
    {
        $item = $this->save();

        $response = $this->actingAs($item->user, 'sanctum')->postJson('/api/publish', [
            'saved_item_id' => $item->id,
            'note' => 'Worth keeping',
            // A forged attempt to rewrite credit must not reach the record.
            'source_url' => 'https://evil.example',
            'creator' => 'Someone Else',
            'platform' => 'Fake',
        ])->assertCreated();

        $response->assertJsonPath('publication.sourceUrl', $item->url);
        $response->assertJsonPath('publication.creator', 'Original Creator');
        $response->assertJsonPath('publication.platform', 'YouTube');
        $response->assertJsonPath('publication.sharePolicy', 'credit');
    }

    public function test_full_media_publish_is_refused_without_a_permissive_license(): void
    {
        $item = $this->save();
        $item->update(['license' => 'All rights reserved']);

        $this->actingAs($item->user, 'sanctum')->postJson('/api/publish', [
            'saved_item_id' => $item->id,
            'share_policy' => 'full',
        ])->assertUnprocessable()->assertJsonValidationErrors('share_policy');
    }

    public function test_a_reshare_keeps_the_original_creator(): void
    {
        $item = $this->save();
        $publication = $this->actingAs($item->user, 'sanctum')->postJson('/api/publish', [
            'saved_item_id' => $item->id,
        ])->assertCreated()->json('publication.id');
        $other = User::factory()->create();

        $response = $this->actingAs($other, 'sanctum')
            ->postJson("/api/publications/{$publication}/reshare", ['note' => 'Passing this on'])
            ->assertCreated();

        $response->assertJsonPath('publication.creator', 'Original Creator');
        $response->assertJsonPath('publication.originalPublicationId', $publication);
    }

    public function test_a_community_shelf_is_member_gated(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $category = CommunityCategory::create(['name' => 'Science']);
        $community = Community::create([
            'category_id' => $category->id,
            'name' => 'Physics Learners',
            'created_by' => $admin->id,
        ]);
        $outsider = User::factory()->create();
        $member = User::factory()->create();
        CommunityMembership::create([
            'community_id' => $community->id,
            'user_id' => $member->id,
            'status' => 'member',
        ]);

        $this->actingAs($outsider, 'sanctum')->getJson("/api/communities/{$community->id}/posts")->assertForbidden();
        $this->actingAs($member, 'sanctum')->getJson("/api/communities/{$community->id}/posts")->assertOk();
        $this->actingAs($outsider, 'sanctum')->postJson("/api/communities/{$community->id}/posts", ['body' => 'Hi'])->assertForbidden();
    }

    public function test_account_deletion_keeps_objects_another_member_still_uses(): void
    {
        $item = $this->save();
        $cloud = MediaObject::create([
            'sha256' => str_repeat('b', 64),
            'path' => 'cloud/shared.pdf',
            'bytes' => 100,
            'mime' => 'application/pdf',
            'state' => 'cloud',
        ]);
        $item->update(['media_object_id' => $cloud->id]);
        $second = SavedItem::create([
            'user_id' => User::factory()->create()->id,
            'url' => 'https://example.test/other',
            'title' => 'Other',
            'kind' => 'pdf',
            'source_type' => 'captured',
            'status' => 'ready',
            'media_object_id' => $cloud->id,
        ]);

        $mediaId = $cloud->id;
        $this->actingAs($item->user, 'sanctum')->deleteJson('/api/user')->assertOk();
        $this->assertNotNull(MediaObject::find($mediaId));

        $this->actingAs($second->user, 'sanctum')->deleteJson('/api/user')->assertOk();
        $this->assertNull(MediaObject::find($mediaId));
    }

    public function test_a_search_result_can_point_at_the_moment_in_a_transcript(): void
    {
        $item = $this->save();
        $this->assertNotEmpty($item->transcript_cues);

        $response = $this->actingAs($item->user, 'sanctum')
            ->getJson('/api/saves/search?q=computation')
            ->assertOk();

        $response->assertJsonPath('items.0.matches.0.seconds', 2);
    }

    public function test_full_text_search_combines_collection_kind_and_status(): void
    {
        $item = $this->save();
        $collection = $item->user->collections()->create(['name' => 'Computing']);
        $item->update(['collection_id' => $collection->id]);
        $query = "/api/saves/search?q=computation&kind=video&collection_id={$collection->id}";

        $this->actingAs($item->user, 'sanctum')->getJson($query.'&status=ready')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $item->id);

        $this->getJson($query.'&status=failed')->assertOk()->assertJsonCount(0, 'items');
        $this->getJson('/api/saves/search?q=computation&kind=unknown')->assertUnprocessable();
    }

    public function test_summaries_are_off_until_the_user_opts_in(): void
    {
        $item = $this->save();
        $item->update(['body_text' => 'Spaced repetition works. Retrieval strengthens memory. Sleep consolidates learning. Notes help.']);

        $this->actingAs($item->user, 'sanctum')
            ->getJson("/api/saves/{$item->id}/summary")
            ->assertOk()
            ->assertJsonPath('enabled', false)
            ->assertJsonPath('summary', null);

        $this->actingAs($item->user, 'sanctum')
            ->putJson('/api/settings/summaries', ['enabled' => true])
            ->assertOk();

        $response = $this->actingAs($item->user, 'sanctum')
            ->getJson("/api/saves/{$item->id}/summary")
            ->assertOk()
            ->assertJsonPath('enabled', true);
        $this->assertStringContainsString('Spaced repetition', (string) $response->json('summary'));
    }

    public function test_a_manifest_can_be_imported_without_forcing_credit(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/imports', [
            'items' => [
                ['url' => 'https://example.test/one', 'title' => 'One', 'kind' => 'article'],
                ['url' => 'https://example.test/one', 'title' => 'Duplicate', 'kind' => 'article'],
            ],
        ])->assertCreated();

        $this->assertSame(1, $response->json('imported'));
        $this->assertSame(1, $response->json('skipped'));
        $this->assertDatabaseHas('saved_items', ['url' => 'https://example.test/one', 'user_id' => $user->id]);
    }

    public function test_health_endpoint_reports_database_status(): void
    {
        $this->getJson('/api/health')->assertOk()->assertJsonPath('status', 'ok');
    }

    public function test_a_publication_has_a_credited_link_preview(): void
    {
        $item = $this->save();
        $publication = $this->actingAs($item->user, 'sanctum')->postJson('/api/publish', [
            'saved_item_id' => $item->id,
        ])->assertCreated()->json('publication.id');

        $this->get("/p/{$publication}")
            ->assertOk()
            ->assertSee('og:title', false)
            ->assertSee('Original Creator');
    }

    public function test_opening_an_item_is_recorded_for_retrieval(): void
    {
        $item = $this->save();

        $this->actingAs($item->user, 'sanctum')->postJson("/api/saves/{$item->id}/open")->assertOk();

        $this->assertDatabaseHas('library_events', [
            'saved_item_id' => $item->id,
            'event' => 'open',
        ]);
    }
}
