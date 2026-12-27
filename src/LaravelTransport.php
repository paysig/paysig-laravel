<?php

declare(strict_types=1);

namespace PaySig\Laravel;

use Illuminate\Http\Client\Factory;

final class LaravelTransport
{
    public function __construct(private Factory $http) {}

    public function __invoke(string $method, string $url, array $headers, string $body): array
    {
        if (!in_array($method, ['GET', 'POST'], true)
            || preg_match('~^https://paysig\.io/api/v2/checkouts(?:/[a-f0-9-]{36})?$~D', $url) !== 1) {
            throw new \RuntimeException('Unsupported PaySig API request.');
        }

        try {
            $response = $this->http->withHeaders($headers)
                ->timeout(25)->connectTimeout(10)
                ->withOptions(['verify' => true, 'allow_redirects' => false, 'stream' => true, 'read_timeout' => 25])
                ->send($method, $url, ['body' => $body]);
            $stream = $response->toPsrResponse()->getBody();
            $raw = '';
            $deadline = microtime(true) + 25;
            try {
                while (!$stream->eof()) {
                    if (microtime(true) > $deadline) {
                        throw new \RuntimeException('Read deadline exceeded.');
                    }
                    $raw .= $stream->read(min(8192, 262145 - strlen($raw)));
                    if (strlen($raw) > 262144) {
                        throw new \RuntimeException('Response size exceeded.');
                    }
                }
            } finally {
                $stream->close();
            }

            return ['status' => $response->status(), 'body' => $raw];
        } catch (\Throwable) {
            // Never attach an HTTP exception that may contain request credentials.
            throw new \RuntimeException('PaySig could not be reached securely. Retry the same order with its saved idempotency key.');
        }
    }
}
