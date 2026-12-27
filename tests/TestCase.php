<?php

declare(strict_types=1);

namespace PaySig\Laravel\Tests;

use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase as OrchestraTestCase;
use PaySig\Laravel\PaySigServiceProvider;

abstract class TestCase extends OrchestraTestCase
{
    protected const ID = '01234567-89ab-cdef-0123-456789abcdef';
    protected const PROJECT = '11111111-2222-4333-8444-555555555555';
    protected const API_SECRET = 'synthetic-api-secret-not-a-real-credential';
    protected const HOOK_SECRET = 'synthetic-webhook-secret-not-a-real-credential';

    protected function getPackageProviders($app): array
    {
        return [PaySigServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('paysig', [
            'api_key' => 'ps_pk_'.str_repeat('a', 48),
            'api_secret' => self::API_SECRET,
            'project_id' => self::PROJECT,
            'webhook_secret' => self::HOOK_SECRET,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    protected function checkout(array $overrides = []): array
    {
        return array_replace([
            'id' => self::ID,
            'checkout_url' => 'https://checkout.paysig.io/c/'.str_repeat('a', 64),
            'order_reference' => 'ORDER-1',
            'amount_usd' => '3.10',
            'order_amount_usd' => '3.10',
            'status' => 'pending',
        ], $overrides);
    }

    protected function event(array $overrides = []): array
    {
        return array_replace([
            'id' => 'synthetic-event-1',
            'projectId' => self::PROJECT,
            'type' => 'invoice.paid',
            'data' => ['checkoutId' => self::ID],
            'livemode' => true,
        ], $overrides);
    }

    protected function signed(array $event, ?int $time = null): array
    {
        $raw = json_encode($event, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $time = (string) ($time ?? time());
        return [$raw, [
            'PaySig-Timestamp' => $time,
            'PaySig-Signature' => 'v1='.hash_hmac('sha256', $time.'.'.$raw, self::HOOK_SECRET),
            'PaySig-Event-Id' => $event['id'],
        ]];
    }
}
