<?php

declare(strict_types=1);

namespace PaySig\Laravel\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use PaySig\Laravel\Exceptions\ConfigurationException;
use PaySig\Laravel\Exceptions\WebhookVerificationException;
use PaySig\Laravel\WebhookVerifier;

final class VerifyPaySigWebhook
{
    public function __construct(private WebhookVerifier $verifier) {}

    public function handle(Request $request, Closure $next): mixed
    {
        try {
            $event = $this->verifier->verify($request);
        } catch (ConfigurationException) {
            return response()->json(['message' => 'PaySig webhook is not configured.'], 503);
        } catch (WebhookVerificationException) {
            return response()->json(['message' => 'Invalid PaySig webhook.'], 401);
        }
        $request->attributes->set('paysig.webhook', $event);

        return $next($request);
    }
}
