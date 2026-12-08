<?php

namespace App\Services;

/**
 * Local, loopback-only filtering proxy used for every outbound media fetch.
 *
 * The URL check in UrlGuard happens before yt-dlp runs, which leaves a
 * DNS-rebinding window: a host can resolve to a public IP for the check and to
 * a private IP for the real connection. This proxy closes that window by
 * resolving and validating the address at connection time and connecting to
 * exactly the address it validated. It also re-checks every redirect hop,
 * including ones yt-dlp follows internally.
 *
 * Usage:
 *   EgressProxy::run(function (string $proxy) { ... pass $proxy to the tool ... });
 */
class EgressProxy
{
    private const CHUNK = 65536;

    /**
     * Run a callback with a proxy URL, or directly under tests (where outbound
     * calls are faked and forking is unnecessary).
     *
     * @param  callable(string)  $callback
     */
    public static function run(callable $callback): mixed
    {
        if (app()->runningUnitTests()) {
            return $callback('');
        }

        $server = @stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if ($server === false) {
            report(new \RuntimeException("Egress proxy could not listen: {$error} ({$errno})"));

            return $callback('');
        }

        $port = (int) substr((string) stream_socket_get_name($server, false), strrpos((string) stream_socket_get_name($server, false), ':') + 1);
        $child = pcntl_fork();

        if ($child === 0) {
            // A Laravel worker handles SIGTERM by finishing its job. The proxy
            // has no job loop and must exit as soon as its parent signals it.
            pcntl_signal(SIGTERM, SIG_DFL);
            pcntl_signal(SIGCHLD, SIG_IGN);
            self::serve($server);
            exit(0);
        }

        if ($child === -1) {
            fclose($server);
            report(new \RuntimeException('Egress proxy could not fork.'));

            return $callback('');
        }

        try {
            return $callback("http://127.0.0.1:{$port}");
        } finally {
            posix_kill($child, SIGTERM);
            pcntl_waitpid($child, $status);
            fclose($server);
        }
    }

    /** The proxy accept loop. Runs only in the forked child. */
    private static function serve($server): void
    {
        while (true) {
            $read = [$server];
            $write = null;
            $except = null;

            if (@stream_select($read, $write, $except, 1) === 0) {
                continue;
            }

            $client = @stream_socket_accept($server, 1);
            if ($client === false) {
                continue;
            }

            $pid = pcntl_fork();
            if ($pid === 0) {
                fclose($server);
                self::handle($client);
                fclose($client);
                exit(0);
            }

            fclose($client);
        }
    }

    /** Handle one tunneled connection. */
    private static function handle($client): void
    {
        $request = self::readHeaders($client);
        if ($request === null || $request === '') {
            return;
        }

        $lines = preg_split('/\r\n|\n/', $request) ?: [];
        $first = trim($lines[0]);
        $parts = preg_split('/\s+/', $first) ?: [];

        $method = strtoupper($parts[0] ?? '');
        $target = $parts[1] ?? '';

        if ($method === 'CONNECT') {
            self::tunnel($client, $target, true);

            return;
        }

        // Absolute-form HTTP request (proxy style): GET http://host/path HTTP/1.1.
        if (preg_match('#^https?://#i', $target)) {
            self::tunnel($client, $target, false, $first, $lines);

            return;
        }

        fwrite($client, "HTTP/1.1 400 Bad Request\r\nConnection: close\r\n\r\n");
    }

    /**
     * Validate a host:port or URL, connect to the validated IP, and relay bytes.
     * A rejected destination gets a 403 and no connection is made.
     *
     * @param  list<string>  $lines
     */
    private static function tunnel($client, string $target, bool $connect, string $originalLine = '', array $lines = []): void
    {
        try {
            $url = $connect ? 'https://'.preg_replace('#:\d+$#', '', $target) : $target;
            [$host, $port] = self::destination($target, $connect);
            $ip = self::validatedIp($url, $host);

            $upstream = stream_socket_client(
                "tcp://{$ip}:{$port}",
                $errno,
                $error,
                15,
                STREAM_CLIENT_CONNECT
            );

            if ($upstream === false) {
                throw new \RuntimeException('Could not reach the validated address.');
            }

            stream_set_blocking($upstream, false);
            stream_set_blocking($client, false);

            if ($connect) {
                fwrite($client, "HTTP/1.1 200 Connection established\r\n\r\n");
                self::relay($client, $upstream);
            } else {
                $path = (string) parse_url($target, PHP_URL_PATH);
                $query = (string) parse_url($target, PHP_URL_QUERY);
                $origin = ($path !== '' ? $path : '/').($query !== '' ? '?'.$query : '');
                // Reconstruct the origin-form request line without the proxy absolute URL.
                $verb = preg_split('/\s+/', $originalLine) ?: [];
                $forward = ($verb[0] ?? 'GET')." {$origin} ".($verb[2] ?? 'HTTP/1.1');
                $headers = [$forward];

                foreach (array_slice($lines, 1) as $line) {
                    if (trim($line) === '') {
                        break;
                    }
                    // Forward everything except hop-by-hop proxy headers.
                    if (! preg_match('/^proxy-/i', $line)) {
                        $headers[] = $line;
                    }
                }
                $headers[] = "Host: {$host}:{$port}";
                $headers[] = 'Connection: close';
                fwrite($upstream, implode("\r\n", $headers)."\r\n\r\n");
                self::relay($client, $upstream);
            }
        } catch (\Throwable $exception) {
            fwrite($client, "HTTP/1.1 403 Forbidden\r\nConnection: close\r\n\r\n");
            report($exception);
        }
    }

    /** @return array{0: string, 1: int} */
    private static function destination(string $target, bool $connect): array
    {
        if ($connect) {
            $host = preg_replace('#:\d+$#', '', $target) ?: $target;
            $port = (int) (preg_match('#:(\d+)$#', $target, $m) ? $m[1] : 443);

            return [$host, $port];
        }

        $host = (string) parse_url($target, PHP_URL_HOST);
        $port = (int) (parse_url($target, PHP_URL_PORT) ?: (str_starts_with($target, 'https://') ? 443 : 80));

        return [$host, $port];
    }

    private static function validatedIp(string $url, string $host): string
    {
        UrlGuard::assertPublicHttp($url);

        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
        if (! filter_var($ip, FILTER_VALIDATE_IP)
            || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw new MediaFetchException('That address is not a public web link.');
        }

        return $ip;
    }

    /** Full-duplex relay until both sides close. */
    private static function relay($a, $b): void
    {
        while (true) {
            $read = [$a, $b];
            $write = null;
            $except = null;

            if (@stream_select($read, $write, $except, 30) === false) {
                break;
            }

            if ($read === []) {
                break;
            }

            foreach ($read as $socket) {
                $other = $socket === $a ? $b : $a;
                $data = fread($socket, self::CHUNK);

                if ($data === false || $data === '') {
                    if (feof($socket)) {
                        return;
                    }

                    continue;
                }

                fwrite($other, $data);
            }
        }
    }

    /** Read headers up to the blank line, bounded so a client cannot exhaust memory. */
    private static function readHeaders($client): ?string
    {
        $buffer = '';
        while (strlen($buffer) < 8192) {
            $chunk = fread($client, 1024);
            if ($chunk === false || $chunk === '') {
                break;
            }
            $buffer .= $chunk;
            if (str_contains($buffer, "\r\n\r\n") || str_contains($buffer, "\n\n")) {
                break;
            }
        }

        return $buffer === '' ? null : $buffer;
    }
}
