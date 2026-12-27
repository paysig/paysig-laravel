<?php

declare(strict_types=1);

namespace PaySig\Laravel\Tests;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;
use PaySig\Laravel\Configuration;
use PaySig\Laravel\Facades\PaySig as PaySigFacade;
use PaySig\Laravel\Http\Middleware\VerifyPaySigWebhook;
use PaySig\Laravel\LaravelTransport;
use PaySig\Laravel\PaySig;
use PaySig\Laravel\PaySigServiceProvider;

final class IntegrationTest extends TestCase
{
    public function test_provider_facade_configuration_publication_and_no_boot_requests(): void
    {
        $service = $this->app->make(PaySig::class);
        $this->assertSame($service, $this->app->make('paysig'));
        $this->assertSame($service, PaySigFacade::getFacadeRoot());
        $paths = ServiceProvider::pathsToPublish(PaySigServiceProvider::class, 'paysig-config');
        $this->assertContains(config_path('paysig.php'), $paths);
        $this->assertArrayHasKey('paysig.webhook', $this->app['router']->getMiddleware());
        Http::assertNothingSent();
    }

    public function test_doctor_checks_configuration_without_printing_credentials_or_connecting(): void
    {
        $this->assertSame(0, Artisan::call('paysig:doctor'));
        $output = Artisan::output();
        $this->assertStringContainsString('API key format', $output);
        $this->assertStringNotContainsString(self::API_SECRET, $output);
        $this->assertStringNotContainsString(self::HOOK_SECRET, $output);
        $this->assertStringNotContainsString('ps_pk_', $output);
        Http::assertNothingSent();
        config()->set('paysig.api_secret', null);
        $this->assertSame(1, Artisan::call('paysig:doctor'));
        $this->assertStringContainsString('Missing or invalid', Artisan::output());
        Http::assertNothingSent();
    }

    public function test_signing_raw_body_and_stable_retry_key_use_the_published_protocol(): void
    {
        $seen = [];
        $checkout = $this->checkout();
        Http::fake(function ($request, $options) use (&$seen, $checkout) {
            $timestamp = $request->header('PaySig-Timestamp')[0];
            $nonce = $request->header('PaySig-Nonce')[0];
            $key = $request->header('Idempotency-Key')[0];
            $canonical = implode("\n", [$timestamp, $nonce, 'POST', '/api/v2/checkouts', hash('sha256', $request->body()), $key]);
            $this->assertSame(hash_hmac('sha256', $canonical, self::API_SECRET), $request->header('PaySig-Signature')[0]);
            $this->assertSame(['amount_usd' => '3.10', 'order_reference' => 'ORDER-1'], json_decode($request->body(), true));
            $this->assertSame('saved-order-key', $key);
            $this->assertTrue($options['verify']);
            $this->assertFalse($options['allow_redirects']);
            $this->assertEquals(25, $options['timeout']);
            $this->assertEquals(10, $options['connect_timeout']);
            $seen[] = $nonce;
            return Http::response($checkout);
        });
        PaySigFacade::createCheckout('3.1', 'ORDER-1', 'saved-order-key');
        PaySigFacade::createCheckout('3.1', 'ORDER-1', 'saved-order-key');
        Http::assertSentCount(2);
        $this->assertNotSame($seen[0], $seen[1]);
    }

    public function test_create_command_requires_a_saved_key_before_any_request(): void
    {
        $this->assertSame(1, Artisan::call('paysig:checkout-create', ['amount' => '3.10', 'reference' => 'ORDER-1']));
        Http::assertNothingSent();
        $this->assertStringContainsString('stable key already saved', Artisan::output());
    }

    public function test_create_command_and_status_command_use_allowlisted_json_output(): void
    {
        Http::fake(fn () => Http::response($this->checkout(['extra_private_field' => 'must-not-display'])));
        $this->assertSame(0, Artisan::call('paysig:checkout-create', ['amount' => '3.10', 'reference' => 'ORDER-1', '--idempotency-key' => 'saved-order-key', '--json' => true]));
        $created = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(self::ID, $created['id']);
        $this->assertArrayHasKey('checkout_url', $created);
        $this->assertArrayNotHasKey('extra_private_field', $created);
        $this->assertSame(0, Artisan::call('paysig:checkout-status', ['checkout' => self::ID, '--json' => true]));
        $status = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertArrayNotHasKey('checkout_url', $status);
        $this->assertArrayNotHasKey('extra_private_field', $status);
        Http::assertSentCount(2);
    }

    public function test_status_rejects_a_response_for_another_checkout(): void
    {
        Http::fake(['paysig.io/*' => Http::response($this->checkout(['id' => self::PROJECT]))]);
        $this->assertSame(1, Artisan::call('paysig:checkout-status', ['checkout' => self::ID]));
    }

    public function test_transport_failure_does_not_echo_sensitive_exception_details_or_retry(): void
    {
        $attempts = 0;
        Http::fake(function () use (&$attempts) { $attempts++; throw new ConnectionException('Request secret: '.self::API_SECRET); });
        $this->assertSame(1, Artisan::call('paysig:checkout-status', ['checkout' => self::ID]));
        $this->assertStringNotContainsString(self::API_SECRET, Artisan::output());
        $this->assertSame(1, $attempts);
    }

    public function test_transport_refuses_redirects_and_oversize_responses(): void
    {
        Http::fakeSequence()->push('', 302, ['Location' => 'https://untrusted.example'])->push(str_repeat('x', 262145), 200);
        for ($i = 0; $i < 2; $i++) {
            $this->assertSame(1, Artisan::call('paysig:checkout-status', ['checkout' => self::ID]));
        }
        Http::assertSentCount(2);
    }

    public function test_transport_refuses_an_alternate_host_before_sending(): void
    {
        $this->expectException(\RuntimeException::class);
        try {
            ($this->app->make(LaravelTransport::class))('GET', 'https://untrusted.example/api/v2/checkouts', [], '');
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_paid_verification_keeps_partial_and_late_payments_safe(): void
    {
        $paysig = $this->app->make(PaySig::class);
        $this->assertSame('paid', $paysig->assertPaidCheckout($this->checkout(['status' => 'paid']), self::ID, 'ORDER-1', '3.10'));
        $this->assertSame('review', $paysig->assertPaidCheckout($this->checkout(['status' => 'paid_late']), self::ID, 'ORDER-1', '3.10'));
        foreach (['pending', 'partially_paid', 'expired'] as $status) {
            try {
                $paysig->assertPaidCheckout($this->checkout(['status' => $status]), self::ID, 'ORDER-1', '3.10');
                $this->fail('Unpaid checkout accepted.');
            } catch (\RuntimeException $exception) {
                $this->assertSame('Payment is not fully confirmed.', $exception->getMessage());
            }
        }
        Http::assertNothingSent();
    }

    public function test_valid_webhook_middleware_preserves_original_bytes_and_needs_no_api_secret(): void
    {
        config()->set('paysig.api_key', null);
        config()->set('paysig.api_secret', null);
        [$raw, $headers] = $this->signed($this->event());
        $request = Request::create('/paysig-fixture', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: $raw);
        foreach ($headers as $key => $value) $request->headers->set($key, $value);
        $middleware = $this->app->make(VerifyPaySigWebhook::class);
        $result = $middleware->handle($request, function (Request $verified) use ($raw) {
            $this->assertSame($raw, $verified->getContent());
            return $verified->attributes->get('paysig.webhook');
        });
        $this->assertSame('synthetic-event-1', $result['id']);
        Http::assertNothingSent();
    }

    public function test_invalid_webhooks_never_reach_the_business_handler(): void
    {
        $cases = [
            $this->signed($this->event(), time() - 600),
            $this->signed($this->event(['projectId' => self::ID])),
            $this->signed($this->event(['livemode' => false])),
        ];
        [$raw, $headers] = $this->signed($this->event());
        $cases[] = [$raw.' ', $headers];
        $headers['PaySig-Event-Id'] = 'different-event';
        $cases[] = [$raw, $headers];
        $cases[] = ['{}', []];
        foreach ($cases as [$body, $signedHeaders]) {
            $request = Request::create('/paysig-fixture', 'POST', content: $body);
            foreach ($signedHeaders as $key => $value) $request->headers->set($key, $value);
            $response = $this->app->make(VerifyPaySigWebhook::class)->handle($request, fn () => $this->fail('Invalid webhook reached business code.'));
            $this->assertSame(401, $response->getStatusCode());
            $this->assertSame(['message' => 'Invalid PaySig webhook.'], $response->getData(true));
        }
    }

    public function test_duplicate_headers_and_oversize_webhooks_are_rejected(): void
    {
        [$raw, $headers] = $this->signed($this->event());
        $request = Request::create('/paysig-fixture', 'POST', content: $raw);
        foreach ($headers as $key => $value) $request->headers->set($key, $value);
        $request->headers->set('PaySig-Event-Id', ['synthetic-event-1', 'other']);
        $middleware = $this->app->make(VerifyPaySigWebhook::class);
        $this->assertSame(401, $middleware->handle($request, fn () => $this->fail())->getStatusCode());
        $raw = str_repeat('x', 131073);
        $request = Request::create('/paysig-fixture', 'POST', content: $raw);
        foreach ($headers as $key => $value) $request->headers->set($key, $value);
        $this->assertSame(401, $middleware->handle($request, fn () => $this->fail())->getStatusCode());
    }

    public function test_unconfigured_webhook_returns_503_without_disclosing_config(): void
    {
        [$raw, $headers] = $this->signed($this->event());
        config()->set('paysig.webhook_secret', null);
        $request = Request::create('/paysig-fixture', 'POST', content: $raw);
        foreach ($headers as $key => $value) $request->headers->set($key, $value);
        $response = $this->app->make(VerifyPaySigWebhook::class)->handle($request, fn () => $this->fail());
        $this->assertSame(503, $response->getStatusCode());
        $this->assertSame(['message' => 'PaySig webhook is not configured.'], $response->getData(true));
    }

    public function test_business_exceptions_are_not_misreported_as_webhook_authentication_errors(): void
    {
        [$raw, $headers] = $this->signed($this->event());
        $request = Request::create('/paysig-fixture', 'POST', content: $raw);
        foreach ($headers as $key => $value) $request->headers->set($key, $value);
        $this->expectExceptionMessage('Business handler failed');
        $this->app->make(VerifyPaySigWebhook::class)->handle($request, fn () => throw new \RuntimeException('Business handler failed'));
    }
}
