<?php

namespace App\Services;

/**
 * Keeps server-side fetches away from internal networks. Only http(s) URLs
 * whose host resolves to a public address are allowed.
 */
class UrlGuard
{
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
}
