<?php

namespace Tests\Feature;

use App\Models\MediaObject;
use App\Models\SavedItem;
use App\Models\User;
use App\Services\WebCapture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WebCaptureTest extends TestCase
{
    use RefreshDatabase;

    /** 1x1 PNG. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    private const PDF_TEXT = 'Lecture notes on hashing. Open addressing uses linear probing to resolve collisions.';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Http::swap(new Factory);
        Process::fake(function ($process) {
            if (basename((string) $process->command[0]) === 'pdftotext') {
                return Process::result(output: self::PDF_TEXT);
            }

            return Process::result(exitCode: 1, errorOutput: 'unexpected command');
        });
    }

    /** HEAD (used by the redirect check) answers 200; GET answers with $get. */
    private function serve(string $url, mixed $get): void
    {
        Http::swap(new Factory);
        Http::fake(function (Request $request) use ($url, $get) {
            if (! str_starts_with($request->url(), $url)) {
                return Http::response('', 404);
            }

            return $request->method() === 'HEAD' ? Http::response('', 200) : $get;
        });
    }

    private function save(string $url, string $kind, string $title = 'Saved title'): SavedItem
    {
        $user = User::factory()->create();
        $response = $this->actingAs($user, 'sanctum')->postJson('/api/saves', [
            'url' => $url,
            'title' => $title,
            'kind' => $kind,
            'source_type' => 'captured',
        ])->assertCreated();

        return SavedItem::findOrFail($response->json('item.id'));
    }

    private function longArticle(): string
    {
        $paragraph = '<p>Hashing maps a key to a slot in a table. Good hash functions spread keys evenly, and collisions must be resolved when two keys land in the same slot.</p>';

        return '<!doctype html><html><head><title>Hashing explained | Notes</title>'
            .'<meta property="og:title" content="Hashing explained">'
            .'<meta property="og:site_name" content="Course Notes">'
            .'<meta property="og:image" content="/images/lead.jpg">'
            .'<script>var tracking = "do not keep";</script><style>p{color:red}</style></head>'
            .'<body><nav><p>Home | Courses | Login</p></nav>'
            .'<article><h1>Hashing explained</h1>'.str_repeat($paragraph, 3).'</article>'
            .'<footer><p>Copyright notice</p></footer></body></html>';
    }

    public function test_an_article_is_read_with_its_credit_and_lead_image(): void
    {
        $url = 'https://notes.example.test/hashing';
        $this->serve($url, Http::response($this->longArticle(), 200, ['Content-Type' => 'text/html; charset=utf-8']));

        $item = $this->save($url, 'article', 'The title the browser guessed');

        $this->assertSame('ready', $item->status);
        $this->assertSame('article', $item->kind);
        $this->assertSame('captured', $item->source_type);
        $this->assertSame('Hashing explained', $item->title);
        $this->assertSame('Course Notes', $item->creator);
        $this->assertSame('notes.example.test', $item->platform);
        $this->assertSame('https://notes.example.test/images/lead.jpg', $item->thumbnail);
        $this->assertStringContainsString('Hashing maps a key', $item->body_text);
        $this->assertStringNotContainsString('do not keep', $item->body_text);
        $this->assertStringNotContainsString('Copyright notice', $item->body_text);
        $this->assertStringNotContainsString('Login', $item->body_text);
        $this->assertNotNull($item->excerpt);
        $this->assertNull($item->media_object_id);
    }

    public function test_a_page_with_little_text_keeps_only_its_link(): void
    {
        $url = 'https://thin.example.test/post';
        $this->serve($url, Http::response('<html><body><p>Sign in to continue.</p></body></html>', 200, ['Content-Type' => 'text/html']));

        $item = $this->save($url, 'article');

        $this->assertSame('failed', $item->status);
        $this->assertSame('link', $item->source_type);
        $this->assertSame('This page has little readable text, so only its link is kept.', $item->failure_reason);
    }

    public function test_a_pdf_is_stored_in_the_cloud_and_its_text_is_kept(): void
    {
        $url = 'https://courses.example.test/notes.pdf';
        $this->serve($url, Http::response('%PDF-1.7 fake pdf body', 200, ['Content-Type' => 'application/pdf']));

        $item = $this->save($url, 'pdf');

        $this->assertSame('ready', $item->status);
        $this->assertSame('pdf', $item->kind);
        $this->assertSame(self::PDF_TEXT, $item->body_text);
        $this->assertStringStartsWith('Lecture notes on hashing', $item->excerpt);
        $media = MediaObject::findOrFail($item->media_object_id);
        $this->assertSame('cloud', $media->state);
        $this->assertSame('application/pdf', $media->mime);
        $this->assertTrue(Storage::disk('local')->exists($media->path));
    }

    public function test_the_owner_can_open_a_stored_pdf(): void
    {
        $url = 'https://courses.example.test/notes.pdf';
        $this->serve($url, Http::response('%PDF-1.7 fake pdf body', 200, ['Content-Type' => 'application/pdf']));
        $user = User::factory()->create();
        $id = $this->actingAs($user, 'sanctum')->postJson('/api/saves', [
            'url' => $url, 'title' => 'Notes', 'kind' => 'pdf', 'source_type' => 'captured',
        ])->json('item.id');

        $this->actingAs($user, 'sanctum')
            ->get("/api/saves/{$id}/media")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/saves')
            ->assertJsonPath('items.0.mediaState', 'cloud');
    }

    public function test_a_scanned_pdf_with_no_text_is_still_kept(): void
    {
        Process::fake(fn () => Process::result(output: "\n  \n"));
        $url = 'https://scans.example.test/scan.pdf';
        $this->serve($url, Http::response('%PDF-1.4 scanned', 200, ['Content-Type' => 'application/pdf']));

        $item = $this->save($url, 'pdf');

        $this->assertSame('ready', $item->status);
        $this->assertNull($item->body_text);
        $this->assertNotNull($item->media_object_id);
    }

    public function test_an_image_is_stored_in_the_cloud(): void
    {
        $url = 'https://images.example.test/diagram.png';
        $this->serve($url, Http::response(base64_decode(self::PNG), 200, ['Content-Type' => 'image/png']));

        $item = $this->save($url, 'image');

        $this->assertSame('ready', $item->status);
        $this->assertSame('image', $item->kind);
        $this->assertSame('diagram', strtolower($item->title));
        $media = MediaObject::findOrFail($item->media_object_id);
        $this->assertSame('image/png', $media->mime);
        $this->assertSame('cloud', $media->state);
    }

    public function test_the_same_pdf_from_two_links_is_stored_once(): void
    {
        Http::fake(fn (Request $request) => $request->method() === 'HEAD'
            ? Http::response('', 200)
            : Http::response('%PDF-1.7 same bytes', 200, ['Content-Type' => 'application/pdf']));

        $this->save('https://a.example.test/one.pdf', 'pdf');
        $this->save('https://b.example.test/two.pdf', 'pdf');

        $this->assertSame(1, MediaObject::count());
    }

    public function test_an_oversized_file_is_rejected_without_a_content_length(): void
    {
        config(['services.media.max_bytes' => 5 * 1024 ** 1024]);
        $big = str_repeat('x', WebCapture::MAX_PAGE_BYTES + 1024); // just over the article cap
        $url = 'https://big.example.test/page';
        $this->serve($url, Http::response($big, 200, ['Content-Type' => 'text/html']));

        $item = $this->save($url, 'article');

        $this->assertSame('failed', $item->status);
        $this->assertStringContainsString('too large', (string) $item->failure_reason);
    }

    public function test_a_direct_document_is_captured_and_can_be_filtered_and_downloaded(): void
    {
        $url = 'https://files.example.test/lesson.csv';
        $content = "Topic,Notes\nPhotosynthesis,Light reactions\n";
        $this->serve($url, Http::response($content, 200, ['Content-Type' => 'text/csv; charset=utf-8']));

        $item = $this->save($url, 'document');

        $this->assertSame('ready', $item->status);
        $this->assertSame('document', $item->kind);
        $this->actingAs($item->user, 'sanctum')->getJson('/api/saves?kind=document')
            ->assertOk()->assertJsonPath('items.0.id', $item->id);
        $this->get("/api/saves/{$item->id}/media")
            ->assertOk()->assertHeader('Content-Type', 'text/csv; charset=utf-8')->assertStreamedContent($content);
    }

    public function test_an_unsupported_file_type_is_refused(): void
    {
        $url = 'https://files.example.test/archive';
        $this->serve($url, Http::response('PK zip body', 200, ['Content-Type' => 'application/zip']));

        $item = $this->save($url, 'article');

        $this->assertSame('failed', $item->status);
        $this->assertStringContainsString('supported page, PDF, document, or image', (string) $item->failure_reason);
        $this->assertSame(0, MediaObject::count());
    }

    public function test_a_redirect_on_the_download_is_not_followed(): void
    {
        $url = 'https://moved.example.test/page';
        $this->serve($url, Http::response('', 302, ['Location' => 'http://127.0.0.1:8001/api/user']));

        $item = $this->save($url, 'article');

        $this->assertSame('failed', $item->status);
        $this->assertStringContainsString('redirects', (string) $item->failure_reason);
    }

    public function test_a_page_that_refuses_access_gets_an_honest_reason(): void
    {
        $url = 'https://private.example.test/doc';
        $this->serve($url, Http::response('', 403));

        $item = $this->save($url, 'pdf');

        $this->assertSame('failed', $item->status);
        $this->assertSame('This page could not be opened. It may be private, removed, or blocking automated reading.', $item->failure_reason);
    }

    public function test_a_connection_failure_gets_a_plain_reason(): void
    {
        $url = 'https://down.example.test/notes.pdf';
        Http::fake(fn (Request $request) => $request->method() === 'HEAD'
            ? Http::response('', 200)
            : Http::failedConnection('cURL error 56: unexpected eof'));

        $item = $this->save($url, 'pdf');

        $this->assertSame('failed', $item->status);
        $this->assertSame('This page could not be reached right now. It will be read again later if you retry.', $item->failure_reason);
    }

    public function test_saving_a_failed_link_again_reads_it_again(): void
    {
        $url = 'https://flaky.example.test/notes.pdf';
        Http::fake(fn (Request $request) => $request->method() === 'HEAD'
            ? Http::response('', 200)
            : Http::failedConnection('timeout'));
        $user = User::factory()->create();
        $first = $this->actingAs($user, 'sanctum')->postJson('/api/saves', [
            'url' => $url, 'title' => 'Notes', 'kind' => 'pdf', 'source_type' => 'captured',
        ])->json('item.id');
        $this->assertSame('failed', SavedItem::find($first)->status);

        $this->serve($url, Http::response('%PDF-1.7 now available', 200, ['Content-Type' => 'application/pdf']));
        $again = $this->actingAs($user, 'sanctum')->postJson('/api/saves', [
            'url' => $url, 'title' => 'Notes', 'kind' => 'pdf', 'source_type' => 'captured',
        ])->assertOk();

        $this->assertSame($first, $again->json('item.id'));
        $this->assertSame('ready', SavedItem::find($first)->status);
        $this->assertSame(1, SavedItem::count());
    }

    public function test_the_page_reader_ignores_navigation_and_scripts(): void
    {
        $page = app(WebCapture::class)->readPage('<html><head><meta name="author" content="A. Writer"></head><body>'
            .'<script>x()</script><nav>menu</nav><main><p>First paragraph of the story.</p><p>Second paragraph.</p></main></body></html>');

        $this->assertSame('A. Writer', $page['author']);
        $this->assertSame("First paragraph of the story.\n\nSecond paragraph.", $page['text']);
    }
}
