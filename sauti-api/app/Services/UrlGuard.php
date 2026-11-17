<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Keeps server-side fetches away from internal networks. Only http(s) URLs
 * whose host resolves to a public address are allowed, and every redirect hop
 * is checked the same way before the link is handed to a downloader.
 */
class UrlGuard
{
    private const MAX_REDIRECTS = 5;

    /**
     * Follow redirects one hop at a time and return the final public URL.
     *
     * @throws MediaFetchException
     */
    public static function resolveFinal(string $url, ?string $proxy = null): string
    {
        $current = $url;

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            self::assertPublicHttp($current);

            try {
                $request = Http::timeout(10)
                    ->withOptions(['allow_redirects' => false])
                    ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; Madini/1.0)']);
                if ($proxy) {
                    $request = $request->withOptions(['proxy' => $proxy]);
                }
                $response = $request->head($current);
            } catch (ConnectionException) {
                // Some sites refuse HEAD or stall; the downloader will report the failure.
                return $current;
            }

            if (! in_array($response->status(), [301, 302, 303, 307, 308], true)) {
                return $current;
            }

            $location = $response->header('Location');
            if ($location === '') {
                return $current;
            }

            $current = self::absolute($current, $location);
        }

        throw new MediaFetchException('This link redirects too many times to be read.');
    }

    /**
     * @throws MediaFetchException
     */
    public static function assertPublicHttp(string $url): void
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = $parts['host'] ?? '';

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new MediaFetchException('Only public web links can be saved.');
        }

        $address = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);

        // gethostbyname returns the hostname unchanged when resolution fails.
        // yt-dlp will report that failure itself, so only a resolved private
        // or reserved address is refused here.
        if (filter_var($address, FILTER_VALIDATE_IP) && ! filter_var(
            $address,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        )) {
            throw new MediaFetchException('That address is not a public web link.');
        }
    }

    /**
     * Turn a Location header into an absolute URL relative to the request.
     *
     * @throws MediaFetchException
     */
    private static function absolute(string $base, string $location): string
    {
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }

        $parts = parse_url($base);
        $origin = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '');
        if (isset($parts['port'])) {
            $origin .= ':'.$parts['port'];
        }

        if (str_starts_with($location, '//')) {
            return ($parts['scheme'] ?? 'https').':'.$location;
        }

        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }

        throw new MediaFetchException('This link redirects somewhere that cannot be followed safely.');
    }
}
