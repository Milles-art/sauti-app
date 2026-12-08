<?php

namespace App\Services;

use App\Models\MediaObject;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Reads a web page, PDF, or image directly over HTTP. The type is decided by
 * the response itself, not by what the client claimed. Every file is checked
 * against a size cap while it downloads, and the final address is checked by
 * UrlGuard before any request is made.
 */
class WebCapture
{
    public const MAX_PAGE_BYTES = 5 * 1024 * 1024;

    public const MAX_PDF_BYTES = 50 * 1024 * 1024;

    public const MAX_IMAGE_BYTES = 20 * 1024 * 1024;

    /** A page with less readable text than this is not worth keeping as an article. */
    public const MIN_ARTICLE_CHARS = 200;

    public const MAX_TEXT_CHARS = 200_000;

    private const WORK_DIR = 'media-work';

    private const CLOUD_DIR = 'cloud';

    private const IMAGE_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    public const DOCUMENT_TYPES = [
        'application/msword' => 'doc',
        'application/vnd.ms-excel' => 'xls',
        'application/vnd.ms-powerpoint' => 'ppt',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
        'application/vnd.oasis.opendocument.text' => 'odt',
        'application/vnd.oasis.opendocument.spreadsheet' => 'ods',
        'application/vnd.oasis.opendocument.presentation' => 'odp',
        'text/csv' => 'csv',
    ];

    private bool $quotaExceeded = false;

    private ?int $userId = null;

    public function __construct(private QuotaService $quota, private PdfText $pdfText) {}

    /**
     * @return array{
     *     kind: 'article'|'pdf'|'document'|'image',
     *     title: ?string,
     *     creator: ?string,
     *     platform: string,
     *     excerpt: ?string,
     *     body_text: ?string,
     *     thumbnail: ?string,
     *     media: ?MediaObject,
     *     quota_exceeded: bool
     * }
     *
     * @throws MediaFetchException with a sentence safe to show the user.
     */
    public function capture(string $url, ?int $userId = null): array
    {
        $this->quotaExceeded = false;
        $this->userId = $userId;

        return EgressProxy::run(function (string $proxy) use ($url): array {
            $final = UrlGuard::resolveFinal($url, $proxy);
            $host = $this->host($final);

            $workDir = Storage::disk('local')->path(self::WORK_DIR.'/'.Str::uuid());
            File::makeDirectory($workDir, 0755, true);

            try {
                $downloaded = $workDir.'/download';
                $response = $this->download($final, $downloaded, $proxy);

                $mime = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
                $type = $this->typeOf($mime, $downloaded);
                $bytes = (int) filesize($downloaded);

                $result = match ($type) {
                    'document' => $this->document($final, $host, $downloaded, $mime),
                    'pdf' => $this->pdf($final, $host, $downloaded, $bytes),
                    'image' => $this->image($final, $host, $downloaded, $bytes, $response->header('Content-Type')),
                    default => $this->article($final, $host, $downloaded, $bytes),
                };

                return [...$result, 'quota_exceeded' => $this->quotaExceeded];
            } finally {
                File::deleteDirectory($workDir);
            }
        });
    }

    /**
     * @throws MediaFetchException
     */
    private function download(string $url, string $to, string $proxy): Response
    {
        try {
            $options = ['allow_redirects' => false, 'stream' => true];
            if ($proxy) {
                $options['proxy'] = $proxy;
            }

            $response = Http::timeout(30)
                ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; Madini/1.0)', 'Accept' => '*/*'])
                ->withOptions($options)
                ->get($url);
        } catch (ConnectionException) {
            throw new MediaFetchException('This page could not be reached right now. It will be read again later if you retry.');
        }

        if ($response->status() >= 300 && $response->status() < 400) {
            throw new MediaFetchException('This page redirects in a way that cannot be followed safely.');
        }

        if (! $response->successful()) {
            throw new MediaFetchException('This page could not be opened. It may be private, removed, or blocking automated reading.');
        }

        // Reject cheaply when the server declares an oversized body.
        $declared = (int) $response->header('Content-Length');
        if ($declared > self::MAX_PDF_BYTES) {
            throw new MediaFetchException('This file is too large to keep.');
        }

        // Stream in bounded chunks so nothing larger than the cap is ever
        // written to disk, even when the server lies about its length.
        $handle = @fopen($to, 'wb');
        if ($handle === false) {
            throw new MediaFetchException('This file could not be prepared for your library.');
        }

        $written = 0;
        try {
            $body = $response->toPsrResponse()->getBody();
            while (! $body->eof()) {
                $chunk = $body->read(self::MAX_PDF_BYTES > 65536 ? 65536 : self::MAX_PDF_BYTES);
                if ($chunk === '') {
                    break;
                }

                $written += strlen($chunk);
                if ($written > self::MAX_PDF_BYTES) {
                    throw new MediaFetchException('This file is too large to keep.');
                }

                fwrite($handle, $chunk);
            }
        } finally {
            fclose($handle);
        }

        return $response;
    }

    private function typeOf(string $mime, string $path): string
    {
        $head = (string) file_get_contents($path, false, null, 0, 8);

        if ($mime === 'application/pdf' || str_starts_with($head, '%PDF')) {
            return 'pdf';
        }

        if (isset(self::IMAGE_TYPES[$mime]) && @getimagesize($path) !== false) {
            return 'image';
        }

        if (isset(self::DOCUMENT_TYPES[$mime])) {
            return 'document';
        }

        if (in_array($mime, ['text/html', 'application/xhtml+xml'], true) || $mime === '') {
            return 'article';
        }

        throw new MediaFetchException('This source did not return a supported page, PDF, document, or image.');
    }

    /** @return array<string, mixed> */
    private function document(string $url, string $host, string $path, string $mime): array
    {
        return [
            'kind' => 'document',
            'title' => $this->titleFromUrl($url) ?? 'Document from '.$host,
            'creator' => $host,
            'platform' => $host,
            'excerpt' => null,
            'body_text' => null,
            'thumbnail' => null,
            'media' => $this->store($path, self::DOCUMENT_TYPES[$mime], $mime),
        ];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws MediaFetchException
     */
    private function pdf(string $url, string $host, string $path, int $bytes): array
    {
        if ($bytes > self::MAX_PDF_BYTES) {
            throw new MediaFetchException('This PDF is too large to keep.');
        }

        $text = $this->pdfText($path);

        return [
            'kind' => 'pdf',
            'title' => $this->titleFromUrl($url) ?? 'PDF from '.$host,
            'creator' => $host,
            'platform' => $host,
            'excerpt' => $text !== null ? Str::limit($text, 2000, '') : null,
            'body_text' => $text,
            'thumbnail' => null,
            'media' => $this->store($path, 'pdf', 'application/pdf'),
        ];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws MediaFetchException
     */
    private function image(string $url, string $host, string $path, int $bytes, ?string $contentType): array
    {
        if ($bytes > self::MAX_IMAGE_BYTES) {
            throw new MediaFetchException('This image is too large to keep.');
        }

        $mime = strtolower(trim(explode(';', (string) $contentType)[0]));

        return [
            'kind' => 'image',
            'title' => $this->titleFromUrl($url) ?? 'Image from '.$host,
            'creator' => $host,
            'platform' => $host,
            'excerpt' => null,
            'body_text' => null,
            'thumbnail' => $url,
            'media' => $this->store($path, self::IMAGE_TYPES[$mime], $mime),
        ];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws MediaFetchException
     */
    private function article(string $url, string $host, string $path, int $bytes): array
    {
        if ($bytes > self::MAX_PAGE_BYTES) {
            throw new MediaFetchException('This page is too large to keep as an article.');
        }

        $page = $this->readPage((string) file_get_contents($path));
        $text = Str::limit($page['text'], self::MAX_TEXT_CHARS, '');

        if (mb_strlen($text) < self::MIN_ARTICLE_CHARS) {
            throw new MediaFetchException('This page has little readable text, so only its link is kept.');
        }

        return [
            'kind' => 'article',
            'title' => $page['title'] ?? $this->titleFromUrl($url) ?? $host,
            'creator' => $page['author'] ?? $page['site'] ?? $host,
            'platform' => $host,
            'excerpt' => Str::limit($text, 2000, ''),
            'body_text' => $text,
            'thumbnail' => $page['image'] !== null ? $this->absolute($url, $page['image']) : null,
            'media' => null,
        ];
    }

    /**
     * Readable text from an HTML document: the main content if the page marks
     * it, otherwise the body, without navigation, scripts or styling.
     *
     * @return array{title: ?string, author: ?string, site: ?string, image: ?string, text: string}
     */
    public function readPage(string $html): array
    {
        $dom = new \DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        $xpath = new \DOMXPath($dom);

        $meta = function (string $name) use ($xpath): ?string {
            $node = $xpath->query("//meta[@property='{$name}' or @name='{$name}']/@content")->item(0);

            return $node && trim($node->nodeValue) !== '' ? trim($node->nodeValue) : null;
        };

        $titleNode = $xpath->query('//title')->item(0);
        $title = $meta('og:title') ?? ($titleNode ? trim($titleNode->textContent) : null);

        foreach (['//script', '//style', '//noscript', '//nav', '//header', '//footer', '//aside', '//form', '//svg', '//iframe'] as $query) {
            foreach ($xpath->query($query) as $node) {
                $node->parentNode?->removeChild($node);
            }
        }

        $root = $xpath->query('//article')->item(0)
            ?? $xpath->query("//*[@role='main']")->item(0)
            ?? $xpath->query('//main')->item(0)
            ?? $xpath->query('//body')->item(0);

        $text = $root ? $this->paragraphs($root) : '';

        return [
            'title' => $title !== null ? Str::limit($title, 190, '') : null,
            'author' => $meta('author') ?? $meta('article:author'),
            'site' => $meta('og:site_name'),
            'image' => $meta('og:image'),
            'text' => $text,
        ];
    }

    private function paragraphs(\DOMNode $root): string
    {
        $parts = [];
        $blocks = $root instanceof \DOMElement ? $root->getElementsByTagName('p') : [];
        foreach ($blocks as $block) {
            $line = trim(preg_replace('/\s+/u', ' ', $block->textContent) ?? '');
            if ($line !== '') {
                $parts[] = $line;
            }
        }

        if ($parts === []) {
            $parts[] = trim(preg_replace('/\s+/u', ' ', $root->textContent) ?? '');
        }

        return implode("\n\n", $parts);
    }

    /**
     * @throws MediaFetchException
     */
    private function pdfText(string $path): ?string
    {
        $text = $this->pdfText->extract($path);

        return $text === null ? null : Str::limit($text, self::MAX_TEXT_CHARS, '');
    }

    /**
     * Content-addressed cloud copy: identical files are kept once.
     */
    private function store(string $path, string $extension, string $mime): ?MediaObject
    {
        $sha = hash_file('sha256', $path);
        $relative = self::CLOUD_DIR.'/'.$sha.'.'.$extension;

        $existing = MediaObject::where('sha256', $sha)->first();
        if ($existing !== null && $existing->state === 'cloud' && Storage::disk('local')->exists($existing->path)) {
            if ($this->userId !== null && ! $this->quota->allows($this->userId, $existing)) {
                $this->quotaExceeded = true;

                return null;
            }

            return $existing;
        }

        $bytes = (int) filesize($path);
        if ($this->userId !== null && $this->quota->used($this->userId) + $bytes > QuotaService::LIMIT_BYTES) {
            $this->quotaExceeded = true;

            return null;
        }

        File::ensureDirectoryExists(dirname(Storage::disk('local')->path($relative)));
        File::copy($path, Storage::disk('local')->path($relative));

        $attributes = [
            'path' => $relative,
            'bytes' => (int) filesize($path),
            'mime' => $mime,
            'state' => 'cloud',
            'expires_at' => null,
        ];

        if ($existing !== null) {
            $existing->update($attributes);

            return $existing;
        }

        return MediaObject::create([...$attributes, 'sha256' => $sha]);
    }

    private function titleFromUrl(string $url): ?string
    {
        $last = basename((string) parse_url($url, PHP_URL_PATH));
        $name = trim(preg_replace('/\.(pdf|html?|jpe?g|png|webp|gif)$/i', '', rawurldecode($last)) ?? '');
        $name = trim(preg_replace('/[-_+]+/', ' ', $name) ?? '');

        return $name === '' ? null : Str::limit(ucfirst($name), 190, '');
    }

    private function host(string $url): string
    {
        return preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST))) ?: 'Web';
    }

    private function absolute(string $base, string $candidate): ?string
    {
        if (preg_match('#^https?://#i', $candidate)) {
            return Str::limit($candidate, 2048, '');
        }

        $parts = parse_url($base);
        $origin = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '');

        return str_starts_with($candidate, '/') ? Str::limit($origin.$candidate, 2048, '') : null;
    }
}
