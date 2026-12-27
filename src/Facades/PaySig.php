<?php

declare(strict_types=1);

namespace PaySig\Laravel\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static array createCheckout(string $amountUsd, string $orderReference, string $idempotencyKey)
 * @method static array getCheckout(string $id)
 * @method static array verifyWebhook(\Illuminate\Http\Request $request)
 * @method static array verifyWebhookPayload(string $rawBody, array $headers)
 * @method static string assertPaidCheckout(array $checkout, string $id, string $orderReference, string $amountUsd)
 * @see \PaySig\Laravel\PaySig
 */
final class PaySig extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \PaySig\Laravel\PaySig::class;
    }
}
