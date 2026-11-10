<?php

namespace Tests\Feature;

use App\Models\Author;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    /**
     * A comment-free post so count/list assertions stay deterministic even
     * though the seeder fills exported posts with demo comments.
     */
    private function freshPost(): Post
    {
        return Post::create([
            'id' => 'test-post-'.bin2hex(random_bytes(6)),
            'handle' => Author::firstOrFail()->handle,
            'date' => now(),
            'body' => 'A quiet post waiting for its first reply.',
        ]);
    }

    public function test_a_visitor_can_read_a_posts_comments(): void
    {
        $post = $this->freshPost();

        $this->getJson("/api/posts/{$post->id}/comments")
            ->assertOk()
            ->assertJsonCount(0);
    }

    public function test_seeded_comment_bodies_match_the_displayed_count(): void
    {
        // The reference export ships counts but no bodies; the seeder fills
        // rows so the badge and the list can never disagree.
        $post = Post::where('comments', '>', 0)->firstOrFail();

        $response = $this->getJson("/api/posts/{$post->id}/comments")->assertOk();

        $this->assertSame($post->comments, count($response->json()));
    }

    public function test_a_user_can_comment_and_the_count_follows(): void
    {
        $post = $this->freshPost();
        $token = User::factory()->create()->createToken('sauti')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/posts/{$post->id}/comments", ['body' => 'This stopped me mid-scroll.'])
            ->assertCreated()
            ->assertJsonPath('comments', 1)
            ->assertJsonPath('comment.body', 'This stopped me mid-scroll.')
            ->assertJsonStructure(['comment' => ['id', 'post_id', 'body', 'created_at', 'author' => ['id', 'name']]]);

        $this->assertDatabaseHas('comments', ['post_id' => $post->id, 'body' => 'This stopped me mid-scroll.']);

        $this->getJson("/api/posts/{$post->id}/comments")
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.body', 'This stopped me mid-scroll.');
    }

    public function test_guests_cannot_comment(): void
    {
        $post = $this->freshPost();
        $before = Comment::count();

        $this->postJson("/api/posts/{$post->id}/comments", ['body' => 'Hi'])->assertUnauthorized();

        $this->assertSame($before, Comment::count());
    }

    public function test_an_empty_comment_is_rejected(): void
    {
        $post = $this->freshPost();
        $token = User::factory()->create()->createToken('sauti')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/posts/{$post->id}/comments", ['body' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['body']);
    }

    public function test_a_user_can_delete_their_own_comment_and_the_count_follows(): void
    {
        $post = $this->freshPost();
        $user = User::factory()->create();
        $token = $user->createToken('sauti')->plainTextToken;

        $comment = Comment::create([
            'user_id' => $user->id,
            'post_id' => $post->id,
            'body' => 'Kept it short.',
        ]);
        $post->increment('comments');

        $this->withToken($token)
            ->deleteJson("/api/comments/{$comment->id}")
            ->assertOk()
            ->assertJsonPath('deleted', true)
            ->assertJsonPath('comments', 0);

        $this->assertDatabaseMissing('comments', ['id' => $comment->id]);
    }

    public function test_a_user_cannot_delete_someone_elses_comment(): void
    {
        $post = $this->freshPost();
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $comment = Comment::create([
            'user_id' => $owner->id,
            'post_id' => $post->id,
            'body' => 'Mine, not yours.',
        ]);

        $this->withToken($intruder->createToken('sauti')->plainTextToken)
            ->deleteJson("/api/comments/{$comment->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('comments', ['id' => $comment->id]);
    }

    public function test_a_missing_post_or_comment_returns_404(): void
    {
        $token = User::factory()->create()->createToken('sauti')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/posts/no-such-post/comments', ['body' => 'Hi'])
            ->assertNotFound();

        $this->withToken($token)->deleteJson('/api/comments/999999')->assertNotFound();
    }

    public function test_comments_are_listed_oldest_first_with_their_author(): void
    {
        $post = $this->freshPost();
        $user = User::factory()->create(['name' => 'Zawadi']);

        foreach (['First', 'Second'] as $index => $body) {
            Comment::create([
                'user_id' => $user->id,
                'post_id' => $post->id,
                'body' => $body,
                'created_at' => now()->addSeconds($index),
                'updated_at' => now()->addSeconds($index),
            ]);
        }

        $this->getJson("/api/posts/{$post->id}/comments")
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.body', 'First')
            ->assertJsonPath('1.body', 'Second')
            ->assertJsonPath('0.author.name', 'Zawadi');
    }
}
