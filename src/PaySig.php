<?php

declare(strict_types=1);

namespace PaySig\Laravel;

use Closure;
use Illuminate\Http\Request;
use PaySig\Sdk\Client;

final class PaySig
{
    /** @param Closure(): Client $clientFactory */
    public function __construct(private Closure $clientFactory, private WebhookVerifier $webhooks) {}

    public function createCheckout(string $amountUsd, string $orderReference, string $idempotencyKey): array
    {
        return ($this->clientFactory)()->createCheckout($amountUsd, $orderReference, $idempotencyKey);
    }

    public function getCheckout(string $id): array
    {
        $checkout = ($this->clientFactory)()->getCheckout($id);
        if (($checkout['id'] ?? null) !== $id) {
            throw new \RuntimeException('PaySig checkout identity mismatch.');
        }

        return $checkout;
    }

    public function verifyWebhook(Request $request): array
    {
        return $this->webhooks->verify($request);
    }

    public function verifyWebhookPayload(string $rawBody, array $headers): array
    {
        return $this->webhooks->verifyPayload($rawBody, $headers);
    }

    public function assertPaidCheckout(array $checkout, string $id, string $orderReference, string $amountUsd): string
    {
        return Client::assertPaidCheckout($checkout, $id, $orderReference, $amountUsd);
    }
}
