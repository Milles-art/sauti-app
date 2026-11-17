<?php

namespace Tests\Feature;

use App\Services\EgressProxy;
use App\Services\MediaFetchException;
use App\Services\UrlGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EgressProxyTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_guard_refuses_private_and_loopback_destinations(): void
    {
        foreach (['http://127.0.0.1/x', 'http://localhost/x', 'http://10.0.0.5/x', 'http://169.254.169.254/latest/meta-data/', 'file:///etc/passwd'] as $url) {
            try {
                UrlGuard::assertPublicHttp($url);
                $this->fail("Expected {$url} to be refused");
            } catch (MediaFetchException $exception) {
                $this->assertStringContainsString('public web link', $exception->getMessage());
            }
        }
    }

    public function test_the_guard_accepts_public_http_urls(): void
    {
        UrlGuard::assertPublicHttp('https://example.com/article');
        UrlGuard::assertPublicHttp('https://www.youtube.com/watch?v=abc');
        $this->assertTrue(true);
    }

    public function test_api_guests_get_json_401_even_without_an_accept_header(): void
    {
        foreach (['/api/saves', '/api/collections', '/api/saves/usage'] as $path) {
            $this->getJson($path)->assertUnauthorized();
            $this->get($path)->assertStatus(401)->assertJson(['message' => 'Unauthenticated.']);
        }

        $this->post('/api/saves')->assertStatus(401)->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_the_proxy_helper_returns_a_callback_result(): void
    {
        $result = EgressProxy::run(fn (string $proxy) => $proxy === '' ? 'direct' : $proxy);

        // Under tests the network is faked, so the helper runs the callback directly.
        $this->assertSame('direct', $result);
    }
}
