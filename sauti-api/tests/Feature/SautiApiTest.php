<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SautiApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_posts_are_listed_newest_first_with_their_author(): void
    {
        $response = $this->getJson('/api/posts');

        $response->assertOk()
            ->assertJsonCount(12)
            ->assertJsonStructure([
                ['id', 'handle', 'date', 'category', 'body', 'kind', 'title', 'tags', 'media', 'poster', 'likes', 'comments', 'reposts', 'source', 'author'],
            ]);

        $posts = $response->json();

        $this->assertSame('Kofi Mensah', $posts[0]['author']['name']);
        $this->assertGreaterThanOrEqual(
            strtotime($posts[1]['date']),
            strtotime($posts[0]['date']),
            'Posts must be ordered newest first.',
        );
    }

    public function test_a_single_post_includes_the_quoted_source_author(): void
    {
        $repost = $this->getJson('/api/posts')->json()[0];

        $this->assertNotNull($repost['source'], 'The seeded first post is a repost.');

        $response = $this->getJson("/api/posts/{$repost['id']}");

        $response->assertOk()
            ->assertJsonPath('id', $repost['id'])
            ->assertJsonPath('author.name', 'Kofi Mensah')
            ->assertJsonPath('source.author.handle', 'safari.notes');
    }

    public function test_posts_can_be_filtered_by_category_and_searched_by_author_name(): void
    {
        $music = $this->getJson('/api/posts?category=Music');

        $music->assertOk();
        $this->assertNotEmpty($music->json());
        $this->assertSame(['Music'], array_unique(array_column($music->json(), 'category')));

        $search = $this->getJson('/api/posts?q=amani');

        $search->assertOk();
        $this->assertNotEmpty($search->json());
        $this->assertSame(
            ['Amani Wanjiru'],
            array_values(array_unique(array_column($search->json('*.author'), 'name'))),
        );
    }

    public function test_unknown_post_and_author_return_404(): void
    {
        $this->getJson('/api/posts/missing-id')->assertNotFound();
        $this->getJson('/api/authors/missing.handle')->assertNotFound();
        $this->getJson('/api/authors/missing.handle/posts')->assertNotFound();
    }

    public function test_creators_categories_and_trending_are_served(): void
    {
        $this->getJson('/api/authors')->assertOk()->assertJsonCount(6);

        $profile = $this->getJson('/api/authors/amani.lens');
        $profile->assertOk()
            ->assertJsonPath('name', 'Amani Wanjiru')
            ->assertJsonPath('location', 'Nairobi, Kenya');

        $this->getJson('/api/authors/amani.lens/posts')->assertOk()->assertJsonCount(2);

        $this->getJson('/api/categories')->assertOk()->assertJsonCount(6);

        $trending = $this->getJson('/api/trending');
        $trending->assertOk()->assertJsonCount(10);
        $this->assertSame('swahili', $trending->json('0.tag'));
        $this->assertSame('3.8K', $trending->json('0.count'));
    }
}
