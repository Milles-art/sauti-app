<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\CommunityCategory;
use App\Models\CommunityMembership;
use App\Models\LearningPath;
use App\Models\LearningPathItem;
use App\Models\SavedItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\FakesMediaTools;
use Tests\TestCase;

class LearningPathTest extends TestCase
{
    use FakesMediaTools;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::fake(['*' => Http::response('', 200)]);
        $this->fakeMediaTools(json_encode(['title' => 'Source', 'uploader' => 'Creator', 'extractor_key' => 'Youtube']) ?: '{}');
    }

    private function item(User $user, string $title = 'Lesson'): SavedItem
    {
        return SavedItem::create([
            'user_id' => $user->id,
            'url' => 'https://www.youtube.com/watch?v='.uniqid(),
            'title' => $title,
            'kind' => 'video',
            'source_type' => 'captured',
            'status' => 'ready',
            'creator' => 'Original Creator',
            'platform' => 'YouTube',
        ]);
    }

    private function shelf(User $user, array $overrides = []): LearningPath
    {
        return LearningPath::create(array_merge([
            'user_id' => $user->id,
            'title' => 'Biology 201',
            'description' => 'A guided path',
            'subject' => 'Biology',
            'level' => 'beginner',
            'visibility' => 'private',
        ], $overrides));
    }

    public function test_a_shelf_keeps_lessons_in_order_and_tracks_progress(): void
    {
        $teacher = User::factory()->create();
        $first = $this->item($teacher, 'Cells');
        $second = $this->item($teacher, 'Genetics');
        $shelf = $this->shelf($teacher);

        $this->actingAs($teacher, 'sanctum')->postJson("/api/learn/{$shelf->id}/items", [
            'saved_item_id' => $first->id,
            'instruction' => 'Watch for the mitochondria.',
        ])->assertCreated();
        $this->actingAs($teacher, 'sanctum')->postJson("/api/learn/{$shelf->id}/items", [
            'saved_item_id' => $second->id,
        ])->assertCreated();

        $this->actingAs($teacher, 'sanctum')->postJson("/api/learn/{$shelf->id}/enroll")->assertCreated();
        $detail = $this->actingAs($teacher, 'sanctum')->getJson("/api/learn/{$shelf->id}")->assertOk();
        $this->assertSame(['Cells', 'Genetics'], array_map(fn ($lesson) => $lesson['item']['title'], $detail->json('path.lessons')));
        $this->assertTrue($detail->json('path.enrolled'));

        $lessonId = $detail->json('path.lessons.0.id');
        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/learn/{$shelf->id}/lessons/{$lessonId}/progress", ['status' => 'completed'])
            ->assertOk();

        $next = $this->actingAs($teacher, 'sanctum')->getJson("/api/learn/{$shelf->id}/next")->assertOk();
        $this->assertSame('Genetics', $next->json('lesson.item.title'));

        $dashboard = $this->actingAs($teacher, 'sanctum')->getJson('/api/learn')->assertOk();
        $this->assertSame(50, $dashboard->json('learning.0.percent'));
    }

    public function test_a_private_shelf_cannot_be_seen_by_another_user(): void
    {
        $teacher = User::factory()->create();
        $shelf = $this->shelf($teacher);
        $this->actingAs($teacher, 'sanctum')->postJson("/api/learn/{$shelf->id}/items", [
            'saved_item_id' => $this->item($teacher)->id,
        ])->assertCreated();

        $other = User::factory()->create();
        $this->actingAs($other, 'sanctum')->getJson("/api/learn/{$shelf->id}")->assertForbidden();
        $this->actingAs($other, 'sanctum')->postJson("/api/learn/{$shelf->id}/enroll")->assertForbidden();
    }

    public function test_a_public_shelf_can_be_enrolled_and_completed_by_anyone(): void
    {
        $teacher = User::factory()->create();
        $shelf = $this->shelf($teacher, ['visibility' => 'public']);
        $lesson = LearningPathItem::create([
            'learning_path_id' => $shelf->id,
            'saved_item_id' => $this->item($teacher)->id,
            'position' => 1,
        ]);
        $learner = User::factory()->create();

        $this->actingAs($learner, 'sanctum')->getJson("/api/learn/{$shelf->id}")->assertOk();
        $this->actingAs($learner, 'sanctum')->postJson("/api/learn/{$shelf->id}/enroll")->assertCreated();
        $this->actingAs($learner, 'sanctum')
            ->postJson("/api/learn/{$shelf->id}/lessons/{$lesson->id}/progress", ['status' => 'completed'])
            ->assertOk();

        $dashboard = $this->actingAs($learner, 'sanctum')->getJson('/api/learn')->assertOk();
        $this->assertSame(100, $dashboard->json('learning.0.percent'));
        $this->assertSame('completed', $dashboard->json('learning.0.status'));
    }

    public function test_a_community_shelf_is_member_gated(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $category = CommunityCategory::create(['name' => 'Science']);
        $community = Community::create([
            'category_id' => $category->id,
            'name' => 'Physics',
            'created_by' => $admin->id,
        ]);
        $teacher = User::factory()->create();
        CommunityMembership::create(['community_id' => $community->id, 'user_id' => $teacher->id, 'status' => 'member']);
        $shelf = $this->shelf($teacher, ['visibility' => 'community', 'community_id' => $community->id]);

        $outsider = User::factory()->create();
        $this->actingAs($outsider, 'sanctum')->getJson("/api/learn/{$shelf->id}")->assertForbidden();

        CommunityMembership::create(['community_id' => $community->id, 'user_id' => $outsider->id, 'status' => 'member']);
        $this->actingAs($outsider, 'sanctum')->getJson("/api/learn/{$shelf->id}")->assertOk();
    }

    public function test_community_shelf_list_only_returns_shared_shelves_to_members(): void
    {
        $owner = User::factory()->create();
        $category = CommunityCategory::create(['name' => 'Science']);
        $community = Community::create([
            'category_id' => $category->id,
            'name' => 'Physics',
            'created_by' => $owner->id,
        ]);
        $shared = $this->shelf($owner, ['visibility' => 'community', 'community_id' => $community->id]);
        $private = $this->shelf($owner);
        $url = "/api/communities/{$community->id}/shelves";

        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($owner, 'sanctum')->getJson($url)->assertForbidden();

        CommunityMembership::create(['community_id' => $community->id, 'user_id' => $owner->id, 'status' => 'member']);

        $this->getJson($url)->assertOk()->assertJsonCount(1, 'shelves')->assertJsonPath('shelves.0.id', $shared->id);
        $this->getJson('/api/learn')->assertOk()->assertJsonFragment(['id' => $private->id, 'visibility' => 'private']);
    }

    public function test_notes_are_private_to_each_learner(): void
    {
        $teacher = User::factory()->create();
        $shelf = $this->shelf($teacher, ['visibility' => 'public']);
        $lesson = LearningPathItem::create([
            'learning_path_id' => $shelf->id,
            'saved_item_id' => $this->item($teacher)->id,
            'position' => 1,
        ]);
        $learner = User::factory()->create();

        $this->actingAs($learner, 'sanctum')
            ->putJson("/api/learn/{$shelf->id}/lessons/{$lesson->id}/notes", ['body' => 'Remember the nucleus.'])
            ->assertOk();
        $this->actingAs($learner, 'sanctum')
            ->getJson("/api/learn/{$shelf->id}/lessons/{$lesson->id}/notes")
            ->assertOk()
            ->assertJsonPath('note', 'Remember the nucleus.');

        $other = User::factory()->create();
        $this->actingAs($other, 'sanctum')
            ->getJson("/api/learn/{$shelf->id}/lessons/{$lesson->id}/notes")
            ->assertOk()
            ->assertJsonPath('note', null);
    }

    public function test_lessons_can_be_reordered(): void
    {
        $teacher = User::factory()->create();
        $shelf = $this->shelf($teacher);
        $first = LearningPathItem::create(['learning_path_id' => $shelf->id, 'saved_item_id' => $this->item($teacher, 'A')->id, 'position' => 1]);
        $second = LearningPathItem::create(['learning_path_id' => $shelf->id, 'saved_item_id' => $this->item($teacher, 'B')->id, 'position' => 2]);

        $this->actingAs($teacher, 'sanctum')
            ->putJson("/api/learn/{$shelf->id}/items/{$second->id}", ['position' => 1])
            ->assertOk();

        $detail = $this->actingAs($teacher, 'sanctum')->getJson("/api/learn/{$shelf->id}")->assertOk();
        $this->assertSame(['B', 'A'], array_map(fn ($lesson) => $lesson['item']['title'], $detail->json('path.lessons')));
    }

    public function test_a_public_shelf_can_be_shared_to_the_feed_with_locked_credit(): void
    {
        $teacher = User::factory()->create();
        $shelf = $this->shelf($teacher, ['visibility' => 'public']);

        $response = $this->actingAs($teacher, 'sanctum')->postJson('/api/publish', [
            'learning_path_id' => $shelf->id,
            'note' => 'Start here',
            'creator' => 'Forged curator',
            'source_url' => 'https://evil.example',
        ])->assertCreated();

        $response->assertJsonPath('publication.creator', $teacher->name);
        $response->assertJsonPath('publication.platform', 'Madini');
        $response->assertJsonPath('publication.sharePolicy', 'credit');
        $this->assertStringEndsWith('/learn/'.$shelf->id, $response->json('publication.sourceUrl'));

        $private = $this->shelf($teacher);
        $this->actingAs($teacher, 'sanctum')->postJson('/api/publish', [
            'learning_path_id' => $private->id,
        ])->assertForbidden();
    }

    public function test_published_shelves_appear_in_the_credited_feed(): void
    {
        $teacher = User::factory()->create();
        $shelf = $this->shelf($teacher, ['visibility' => 'public']);
        $this->actingAs($teacher, 'sanctum')->postJson('/api/publish', [
            'learning_path_id' => $shelf->id,
        ])->assertCreated();

        $feed = $this->getJson('/api/publications')->assertOk();
        $feed->assertJsonPath('publications.0.title', 'Biology 201');
        $feed->assertJsonPath('publications.0.creator', $teacher->name);
    }

    public function test_a_shared_item_can_be_saved_into_another_library_with_its_credit(): void
    {
        $teacher = User::factory()->create();
        $item = $this->item($teacher, 'Cell structure');
        $item->update(['status' => 'ready']);
        $shelf = $this->shelf($teacher, ['visibility' => 'public']);
        LearningPathItem::create(['learning_path_id' => $shelf->id, 'saved_item_id' => $item->id, 'position' => 1]);
        $publication = $this->actingAs($teacher, 'sanctum')->postJson('/api/publish', [
            'learning_path_id' => $shelf->id,
        ])->assertCreated()->json('publication.id');

        $learner = User::factory()->create();
        $response = $this->actingAs($learner, 'sanctum')
            ->postJson("/api/publications/{$publication}/save")
            ->assertCreated();

        $this->assertFalse($response->json('duplicate'));
        $this->assertDatabaseHas('saved_items', [
            'user_id' => $learner->id,
            'title' => 'Biology 201',
            'creator' => $teacher->name,
            'source_type' => 'provided',
        ]);

        $this->actingAs($learner, 'sanctum')
            ->postJson("/api/publications/{$publication}/save")
            ->assertOk()
            ->assertJsonPath('duplicate', true);
    }

    public function test_a_shared_shelf_can_be_forked_with_credited_link_items(): void
    {
        $teacher = User::factory()->create();
        $original = $this->item($teacher, 'Original lesson');
        $shelf = $this->shelf($teacher, ['visibility' => 'public']);
        LearningPathItem::create([
            'learning_path_id' => $shelf->id,
            'saved_item_id' => $original->id,
            'position' => 1,
            'instruction' => 'Watch this first',
        ]);
        $learner = User::factory()->create();

        $response = $this->actingAs($learner, 'sanctum')
            ->postJson("/api/learn/{$shelf->id}/fork")
            ->assertCreated();

        $copyId = $response->json('path.id');
        $this->assertSame('Copy of Biology 201', $response->json('path.title'));
        $this->assertSame($learner->id, $response->json('path.ownerId'));
        $copy = LearningPath::findOrFail($copyId);
        $this->assertCount(1, $copy->items);
        $this->assertSame('link_only', $copy->items->first()->savedItem->status);
        $this->assertSame('Original Creator', $copy->items->first()->savedItem->creator);
        $this->assertSame('Watch this first', $copy->items->first()->instruction);
        $this->assertSame(1, LearningPath::where('user_id', $teacher->id)->count());
    }

    public function test_revisit_surfaces_old_unopened_items_only(): void
    {
        $user = User::factory()->create();
        $old = $this->item($user, 'Long ago');
        SavedItem::where('id', $old->id)->update(['created_at' => now()->subDays(20)]);
        $this->item($user, 'Just now');

        $result = $this->actingAs($user, 'sanctum')->getJson('/api/learn/revisit')->assertOk();
        $this->assertCount(1, $result->json('items'));
        $this->assertSame('Long ago', $result->json('items.0.title'));

        $this->actingAs($user, 'sanctum')->postJson("/api/saves/{$old->id}/open")->assertOk();
        $result = $this->actingAs($user, 'sanctum')->getJson('/api/learn/revisit')->assertOk();
        $this->assertCount(0, $result->json('items'));
    }

    public function test_export_includes_shelves(): void
    {
        $teacher = User::factory()->create();
        $shelf = $this->shelf($teacher, ['visibility' => 'public']);
        LearningPathItem::create([
            'learning_path_id' => $shelf->id,
            'saved_item_id' => $this->item($teacher, 'Cells')->id,
            'position' => 1,
            'instruction' => 'Watch closely',
        ]);

        $id = $this->actingAs($teacher, 'sanctum')->postJson('/api/exports')->assertStatus(202)->json('export.id');
        $this->actingAs($teacher, 'sanctum')->getJson("/api/exports/{$id}")->assertOk()->assertJsonPath('export.status', 'ready');

        $path = \App\Models\Export::findOrFail($id)->path;
        $archive = new \ZipArchive;
        $archive->open(Storage::disk('local')->path($path));
        $manifest = json_decode($archive->getFromName('manifest.json'), true);
        $archive->close();

        $this->assertSame('Biology 201', $manifest['shelves'][0]['title']);
        $this->assertSame('Cells', $manifest['shelves'][0]['lessons'][0]['title']);
    }
}
