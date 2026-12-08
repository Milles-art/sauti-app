<?php

namespace Tests\Feature;

use App\Models\CatalogItem;
use App\Models\LearningPath;
use App\Models\Publication;
use App\Models\Subject;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogSeeder::class);
    }

    public function test_subjects_are_arranged_into_genres(): void
    {
        $response = $this->getJson('/api/subjects')->assertOk();

        $genres = collect($response->json('subjects'));
        $this->assertTrue($genres->contains('name', 'Science'));
        $this->assertTrue($genres->contains('name', 'Technology'));

        $science = $genres->firstWhere('name', 'Science');
        $this->assertNotEmpty($science['subjects']);
        $this->assertSame('Biology', $science['subjects'][0]['name']);
        $this->assertGreaterThan(0, $science['subjects'][0]['shelfCount']);
    }

    public function test_a_subject_exposes_its_shelves_and_credited_materials(): void
    {
        $response = $this->getJson('/api/subjects/biology')->assertOk();

        $response->assertJsonPath('subject.name', 'Biology');
        $response->assertJsonPath('subject.genre', 'Science');
        $this->assertGreaterThan(0, count($response->json('paths')));
        $this->assertGreaterThan(0, count($response->json('items')));

        $item = $response->json('items.0');
        $this->assertNotEmpty($item['creator']);
        $this->assertNotEmpty($item['sourceUrl']);
        $this->assertContains($item['readingMode'], ['download', 'online', 'preview']);
    }

    public function test_books_are_online_only_and_no_file_is_stored(): void
    {
        $book = CatalogItem::where('reading_mode', 'online')->firstOrFail();
        $this->assertNotNull($book->reader_url);
        $this->assertNull($book->savedItem->media_object_id);
        $this->assertSame('link_only', $book->savedItem->status);
    }

    public function test_social_shares_point_straight_to_a_learn_shelf(): void
    {
        $publication = Publication::firstOrFail();
        $this->assertStringContainsString('/learn/', $publication->source_url);

        $pathId = (int) last(explode('/', $publication->source_url));
        $this->assertNotNull(LearningPath::find($pathId));

        $this->getJson('/api/publications')
            ->assertOk()
            ->assertJsonPath('publications.0.sourceUrl', $publication->source_url);
    }

    public function test_seeding_twice_does_not_duplicate_the_catalog(): void
    {
        $before = [Subject::count(), CatalogItem::count(), Publication::count()];
        $this->seed(CatalogSeeder::class);
        $this->assertSame($before, [Subject::count(), CatalogItem::count(), Publication::count()]);
    }
}
