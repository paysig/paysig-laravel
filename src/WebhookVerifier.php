<?php

declare(strict_types=1);

namespace PaySig\Laravel;

use Illuminate\Http\Request;
use PaySig\Laravel\Exceptions\WebhookVerificationException;
use PaySig\Sdk\Client;

final class WebhookVerifier
{
    public function __construct(private Configuration $configuration) {}

    public function verify(Request $request): array
    {
        $headers = [];
        foreach (['PaySig-Timestamp', 'PaySig-Signature', 'PaySig-Event-Id'] as $name) {
            $values = $request->headers->all($name);
            if (count($values) !== 1) {
                throw new WebhookVerificationException('Invalid PaySig webhook.');
            }
            $headers[$name] = $values[0];
        }

        return $this->verifyPayload($request->getContent(), $headers);
    }

    public function verifyPayload(string $rawBody, array $headers): array
    {
        [$secret, $project] = $this->configuration->webhookCredentials();
        $normalized = [];
        foreach ($headers as $name => $value) {
            if (!is_string($name) || !is_string($value) || array_key_exists(strtolower($name), $normalized)) {
                throw new WebhookVerificationException('Invalid PaySig webhook.');
            }
            $normalized[strtolower($name)] = $value;
        }
        try {
            return Client::verifyWebhook($rawBody, $normalized, $secret, $project);
        } catch (\Throwable) {
            throw new WebhookVerificationException('Invalid PaySig webhook.');
        }
    }
}
