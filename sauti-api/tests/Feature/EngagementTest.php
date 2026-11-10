<?php

namespace Tests\Feature;

use App\Models\Author;
use App\Models\Follow;
use App\Models\Like;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EngagementTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->user = User::factory()->create();
    }

    public function test_a_user_can_like_and_unlike_a_post(): void
    {
        $post = Post::firstOrFail();
        $base = $post->likes;

        $this->withToken($this->user->createToken('sauti')->plainTextToken)
            ->postJson("/api/posts/{$post->id}/like")
            ->assertOk()
            ->assertJsonPath('liked', true)
            ->assertJsonPath('likes', $base + 1);

        $this->assertDatabaseHas('likes', ['user_id' => $this->user->id, 'post_id' => $post->id]);

        $this->withToken($this->user->createToken('sauti')->plainTextToken)
            ->deleteJson("/api/posts/{$post->id}/like")
            ->assertOk()
            ->assertJsonPath('liked', false)
            ->assertJsonPath('likes', $base);

        $this->assertDatabaseMissing('likes', ['user_id' => $this->user->id, 'post_id' => $post->id]);
    }

    public function test_liking_twice_counts_once(): void
    {
        $post = Post::firstOrFail();
        $base = $post->likes;
        $token = $this->user->createToken('sauti')->plainTextToken;

        $this->withToken($token)->postJson("/api/posts/{$post->id}/like")->assertOk();
        $this->withToken($token)->postJson("/api/posts/{$post->id}/like")->assertOk();

        $this->assertSame(1, Like::count(), 'Repeated likes must not duplicate rows.');
        $this->assertSame($base + 1, $post->refresh()->likes);
    }

    public function test_guests_cannot_like_or_follow(): void
    {
        $post = Post::firstOrFail();
        $author = Author::firstOrFail();

        $this->postJson("/api/posts/{$post->id}/like")->assertUnauthorized();
        $this->deleteJson("/api/posts/{$post->id}/like")->assertUnauthorized();
        $this->postJson("/api/authors/{$author->handle}/follow")->assertUnauthorized();
        $this->deleteJson("/api/authors/{$author->handle}/follow")->assertUnauthorized();

        $this->assertSame(0, Like::count() + Follow::count());
    }

    public function test_a_user_can_follow_and_unfollow_a_creator(): void
    {
        $author = Author::firstOrFail();
        $base = $author->followers;
        $token = $this->user->createToken('sauti')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/authors/{$author->handle}/follow")
            ->assertOk()
            ->assertJsonPath('following', true)
            ->assertJsonPath('followers', $base + 1);

        $this->withToken($token)
            ->deleteJson("/api/authors/{$author->handle}/follow")
            ->assertOk()
            ->assertJsonPath('following', false)
            ->assertJsonPath('followers', $base);

        $this->assertSame(0, Follow::count());
    }

    public function test_feeds_and_profiles_reflect_the_requesters_likes_and_follows(): void
    {
        $post = Post::firstOrFail();
        $author = Author::firstOrFail();

        // Signed out first: no flags of this requester, counts still server truth.
        $this->getJson('/api/posts')
            ->assertOk()
            ->assertJsonPath("0.liked", false);
        $this->getJson('/api/authors')
            ->assertOk()
            ->assertJsonPath("0.following", false);

        $token = $this->user->createToken('sauti')->plainTextToken;

        $this->withToken($token)->postJson("/api/posts/{$post->id}/like")->assertOk();
        $this->withToken($token)->postJson("/api/authors/{$author->handle}/follow")->assertOk();

        // Signed in: the same rows come back flagged.
        $feed = $this->withToken($token)->getJson('/api/posts')->assertOk()->json();
        $liked = array_values(array_filter($feed, fn (array $p) => $p['id'] === $post->id))[0] ?? null;
        $this->assertNotNull($liked);
        $this->assertTrue($liked['liked'], 'The liker must see their own like in the feed.');
        $this->assertSame($post->refresh()->likes, $liked['likes']);

        $authors = $this->withToken($token)->getJson('/api/authors')->assertOk()->json();
        $target = array_values(array_filter($authors, fn (array $a) => $a['handle'] === $author->handle))[0] ?? null;
        $this->assertNotNull($target);
        $this->assertTrue($target['following'], 'The follower must appear as following in the list.');

        // Creator profile and its posts carry the flags too.
        $profile = $this->withToken($token)->getJson("/api/authors/{$author->handle}")->assertOk();
        $profile->assertJsonPath('following', true);

        $theirPosts = $this->withToken($token)->getJson("/api/authors/{$author->handle}/posts")->assertOk()->json();
        $matching = array_values(array_filter($theirPosts, fn (array $p) => $p['id'] === $post->id));
        if ($matching !== []) {
            $this->assertTrue($matching[0]['liked'], 'Profile posts must carry the liked flag.');
        }
    }

    public function test_a_missing_post_or_author_returns_404(): void
    {
        $token = $this->user->createToken('sauti')->plainTextToken;

        $this->withToken($token)->postJson('/api/posts/does-not-exist/like')->assertNotFound();
        $this->withToken($token)->postJson('/api/authors/no-such-handle/follow')->assertNotFound();
    }
}
