<?php

namespace Tests\Feature;

use App\Models\Author;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublishingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    private function tokenFor(User $user): string
    {
        return $user->createToken('sauti')->plainTextToken;
    }

    public function test_guests_cannot_publish_or_upload(): void
    {
        $this->postJson('/api/posts', ['body' => 'Hi', 'kind' => 'text'])->assertUnauthorized();
        $this->postJson('/api/uploads', ['kind' => 'image'])->assertUnauthorized();

        $this->assertSame(0, Post::count() - 12, 'The seed must be untouched.');
    }

    public function test_a_user_can_publish_a_text_post(): void
    {
        $user = User::factory()->create(['name' => 'Amani Tester']);
        $token = $this->tokenFor($user);

        $response = $this->withToken($token)
            ->postJson('/api/posts', [
                'body' => 'First light over the Mara — nothing beats an early start.',
                'kind' => 'text',
                'category' => 'Nature',
                'tags' => ['#Wildlife', 'Kenya'],
            ])
            ->assertCreated()
            ->assertJsonStructure([
                'id', 'handle', 'date', 'category', 'body', 'kind', 'title', 'tags',
                'media', 'poster', 'likes', 'comments', 'reposts', 'source', 'author', 'liked',
            ])
            ->assertJsonPath('author.name', 'Amani Tester')
            ->assertJsonPath('handle', 'amani.tester')
            ->assertJsonPath('likes', 0)
            ->assertJsonPath('comments', 0)
            ->assertJsonPath('liked', false)
            ->assertJsonPath('tags', ['wildlife', 'kenya']);

        $id = $response->json('id');
        $this->assertMatchesRegularExpression('/^[a-z0-9]{32}$/', $id);

        // The post leads the feed and lives on the user's creator profile.
        $this->getJson('/api/posts')->assertOk()->assertJsonPath('0.id', $id);
        $this->getJson('/api/authors/amani.tester')->assertOk()->assertJsonPath('name', 'Amani Tester');
        $this->getJson('/api/authors/amani.tester/posts')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $id);

        $this->assertSame('amani.tester', $user->fresh()->author_handle);
    }

    public function test_publishing_reuses_the_users_creator_profile(): void
    {
        $user = User::factory()->create(['name' => 'Zawadi Kileo']);
        $token = $this->tokenFor($user);

        $this->withToken($token)->postJson('/api/posts', ['body' => 'One', 'kind' => 'text'])->assertCreated();
        $this->withToken($token)->postJson('/api/posts', ['body' => 'Two', 'kind' => 'text'])->assertCreated();

        $this->assertSame(1, Author::where('name', 'Zawadi Kileo')->count());
        $this->assertSame(2, Post::where('handle', 'zawadi.kileo')->count());
        $this->assertSame(1, Author::count() - 6, 'Only one new creator profile may exist.');
    }

    public function test_handles_taken_by_seeded_creators_are_suffixed(): void
    {
        // Seeded creators include the handle `kofi.beats`.
        $user = User::factory()->create(['name' => 'Kofi Beats']);
        $token = $this->tokenFor($user);

        $this->withToken($token)
            ->postJson('/api/posts', ['body' => 'A different Kofi.', 'kind' => 'text'])
            ->assertCreated()
            ->assertJsonPath('handle', 'kofi.beats.2');

        $this->assertNotNull(Author::find('kofi.beats'));
        $this->assertNotNull(Author::find('kofi.beats.2'));
    }

    public function test_validation_rejects_incomplete_or_invalid_posts(): void
    {
        $token = $this->tokenFor(User::factory()->create());

        $this->withToken($token)->postJson('/api/posts', ['kind' => 'text'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['body']);

        $this->withToken($token)->postJson('/api/posts', ['body' => 'Hi', 'kind' => 'vine'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['kind']);

        $this->withToken($token)->postJson('/api/posts', ['body' => 'Hi', 'kind' => 'text', 'category' => 'Nope'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category']);

        // Non-text posts must carry media.
        $this->withToken($token)->postJson('/api/posts', ['body' => 'Look', 'kind' => 'image'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['media']);

        // Only six tags, each a real string.
        $this->withToken($token)->postJson('/api/posts', [
            'body' => 'Hi',
            'kind' => 'text',
            'tags' => ['a', 'b', 'c', 'd', 'e', 'f', 'g'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['tags']);

        // Media URLs must be hosted files, never foreign schemes.
        $this->withToken($token)->postJson('/api/posts', [
            'body' => 'Hi',
            'kind' => 'image',
            'media' => 'javascript:alert(1)',
        ])->assertUnprocessable()->assertJsonValidationErrors(['media']);
    }

    public function test_tags_are_normalized_and_deduplicated(): void
    {
        $token = $this->tokenFor(User::factory()->create());

        $this->withToken($token)
            ->postJson('/api/posts', [
                'body' => 'Golden hour.',
                'kind' => 'text',
                'tags' => ['#Sunset', 'sunset', '  Kenya ', 'Maasai Mara'],
            ])
            ->assertCreated()
            ->assertJsonPath('tags', ['sunset', 'kenya', 'maasai mara']);
    }

    public function test_an_image_can_be_uploaded_and_used_on_a_post(): void
    {
        Storage::fake('public');
        $token = $this->tokenFor(User::factory()->create());

        $upload = $this->withToken($token)->post('/api/uploads', [
            'kind' => 'image',
            'file' => UploadedFile::fake()->create('photo.jpg', 64, 'image/jpeg'),
        ])->assertCreated()->assertJsonStructure(['url', 'kind', 'mime', 'bytes']);

        $url = $upload->json('url');
        $this->assertStringContainsString('/storage/uploads/image/', $url);
        $this->assertSame('image/jpeg', $upload->json('mime'));

        // …and can be attached to a published post.
        $this->get(parse_url($url, PHP_URL_PATH))->assertOk();

        $post = $this->withToken($token)
            ->postJson('/api/posts', [
                'body' => 'A giraffe at dusk.',
                'kind' => 'image',
                'media' => $url,
            ])
            ->assertCreated()
            ->assertJsonPath('kind', 'image')
            ->assertJsonPath('media', $url);

        $this->assertDatabaseHas('posts', ['id' => $post->json('id'), 'media' => $url]);
    }

    public function test_uploads_reject_files_that_do_not_match_the_kind(): void
    {
        Storage::fake('public');
        $token = $this->tokenFor(User::factory()->create());

        $this->withToken($token)
            ->post('/api/uploads', [
                'kind' => 'image',
                'file' => UploadedFile::fake()->create('clip.mp4', 500, 'video/mp4'),
            ])
            ->assertUnprocessable();

        $this->assertSame(0, count(Storage::disk('public')->allFiles()));
    }

    public function test_oversized_uploads_are_rejected(): void
    {
        Storage::fake('public');
        $token = $this->tokenFor(User::factory()->create());

        // Images cap at 8 MB.
        $this->withToken($token)
            ->post('/api/uploads', [
                'kind' => 'image',
                'file' => UploadedFile::fake()->create('huge.jpg', 9000, 'image/jpeg'),
            ])
            ->assertUnprocessable();

        $this->assertSame(0, count(Storage::disk('public')->allFiles()));
    }

    public function test_an_unknown_post_or_upload_kind_returns_404_or_422(): void
    {
        $token = $this->tokenFor(User::factory()->create());

        $this->withToken($token)->postJson('/api/posts', ['body' => 'Hi'])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/uploads', ['kind' => 'text'])->assertUnprocessable();
    }
}
