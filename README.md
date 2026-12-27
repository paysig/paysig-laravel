# PaySig for Laravel — 0.1.0-beta.1

Publisher: **PaySig Technologies Ltd** · [Integration guide](https://docs.paysig.io/sdks#laravel) · [Support](mailto:support@paysig.io).

Official Laravel integration maintained by **PaySig Technologies Ltd**. Targets Laravel 12 and 13, using the published `paysig/server-sdk` protocol implementation. MIT-licensed beta; the PaySig service requires an active, verified project and enabled payment methods. No wallet phrase or private key is used by this package.

PHP 8.2+ for Laravel 12; PHP 8.3+ for Laravel 13. PHP JSON, cURL and the extensions required by your Laravel version must be available. This package runs only on your backend.

## Install

```sh
composer require paysig/laravel:0.1.0-beta.1 paysig/server-sdk:0.2.0-beta.1
php artisan vendor:publish --tag=paysig-config
```

Both beta packages are named explicitly so your application's general minimum stability can remain `stable`. Provider discovery is automatic. Do not add a service provider manually unless your application disables Composer package discovery. In that case, add `PaySig\Laravel\PaySigServiceProvider::class` to `bootstrap/providers.php`.

The provider registers a singleton `PaySig\Laravel\PaySig` service, the `paysig` container alias, the optional `PaySig\Laravel\Facades\PaySig` facade, the `paysig.webhook` middleware alias and three Artisan commands. It registers no public routes, migrations, schedulers, order handlers or automatic requests.

## Configuration

Set these values in your server's environment or secret manager:

```dotenv
PAYSIG_API_KEY=
PAYSIG_API_SECRET=
PAYSIG_PROJECT_ID=
PAYSIG_WEBHOOK_SECRET=
```

Use the **separate webhook signing secret**, not the API secret, for `PAYSIG_WEBHOOK_SECRET`. `config/paysig.php` reads environment values and supports Laravel configuration caching:

```sh
php artisan paysig:doctor
php artisan config:cache
```

After changing credentials, rebuild the configuration cache and restart long-lived application workers using your normal deployment process. Keep `.env`, cached configuration and server logs private. Do not put credentials into browser code, mobile apps, source control or command-line arguments. Doctor prints status only, never credential values, and does not contact PaySig.

## Create checkout from a saved order

Inject the service into your controller or application service:

```php
use PaySig\Laravel\PaySig;

// $order comes from YOUR authorized order database.
// Save a stable PaySig idempotency key on the order before making this request.
$checkout = app(PaySig::class)->createCheckout(
    $order->total_usd,           // trusted decimal STRING, e.g. '25.00'
    $order->reference,
    $order->paysig_idempotency_key,
);

// Persist $checkout['id'] with the order before redirecting the customer.
return redirect()->away($checkout['checkout_url']);
```

Or import `PaySig\Laravel\Facades\PaySig` and call the same methods statically. The amount must come from your trusted backend order calculation. USD strings support up to two decimal places, from $0.01 to $10,000,000. No FX conversion is performed.

The customer chooses an enabled token/network on hosted checkout. If a create response is lost, retry the **same order and body with its saved idempotency key**. The SDK signs each attempt with a fresh nonce. It performs no automatic retries and does not generate or store order keys for you.

## Webhooks

Configure a public HTTPS endpoint on your merchant backend in PaySig's dashboard. Add a POST route to `routes/api.php` after enabling API routing in your Laravel application:

```php
use App\Http\Controllers\PaySigWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/paysig/webhook', PaySigWebhookController::class)
    ->middleware('paysig.webhook');
```

Implement `PaySigWebhookController` in your own application. The verified event is available as:

```php
$event = $request->attributes->get('paysig.webhook');
```

The middleware checks the exact raw request body, signature, five-minute timestamp window, event ID, project identity and mainnet flag before your handler runs. Invalid authentication returns generic HTTP 401; missing webhook configuration returns 503. Original bytes remain available. It does not swallow downstream application errors or return success on behalf of your handler.

API routes avoid browser CSRF middleware. If you deliberately put the endpoint in `web.php`, configure only that webhook path as a CSRF exception using your Laravel version's documented method; do not disable CSRF globally. This package never changes CSRF configuration.

For a custom integration, call `app(PaySig::class)->verifyWebhook($request)`, or `verifyWebhookPayload($rawBody, $flatStringHeaders)`. Verification throws `PaySig\Laravel\Exceptions\WebhookVerificationException`; missing project/signing configuration throws `ConfigurationException`. Preserve the original bytes rather than encoding parsed JSON again.

### Fulfilment belongs to your application

1. Durably accept the event using a database unique constraint on its event ID. Use a transaction or order lock so repeated deliveries cannot fulfil twice. Do not use an in-memory/cache-only flag as your sole receipt ledger.
2. Fulfil only `invoice.paid`. `payment.confirmed` may represent a partial receipt. Match the event's `data.checkoutId` to the checkout already saved on your order.
3. Fetch that saved checkout using `getCheckout($savedCheckoutId)` and call:

```php
$result = $paysig->assertPaidCheckout(
    $checkout,
    $order->paysig_checkout_id,
    $order->reference,
    $order->total_usd,
);
```

4. Only `paid` permits your normal atomic fulfilment update. `paid_late` returns `review`; partial, pending or expired states throw. Checkout/order/amount mismatches also throw. A customer fee is separate from the base order amount.
5. Acknowledge 2xx only after durable processing/acceptance. Let failed processing return an error so it can be retried. Browser returns are navigation hints and never proof of payment.

The package deliberately does not create your order schema, dispatch fulfilment automatically, deduplicate events for you, refund payments, subscribe customers or sign blockchain transactions.

## Artisan commands

```sh
# Local configuration status only; no API call and no secrets printed.
php artisan paysig:doctor

# Creates a REAL hosted checkout when configured with real credentials.
# Use your already-saved order reference, USD total and stable retry key.
php artisan paysig:checkout-create 25.00 ORDER-1001 --idempotency-key=checkout-order-1001

# Read-only lookup of an existing saved checkout UUID.
php artisan paysig:checkout-status 01234567-89ab-cdef-0123-456789abcdef

# Selected checkout fields only; never the raw API response.
php artisan paysig:checkout-status 01234567-89ab-cdef-0123-456789abcdef --json
```

`--json` also works on `paysig:checkout-create`. Exit code 0 means the command succeeded; 1 indicates invalid configuration/input or an unsuccessful request. The create command refuses to run without a stable key and never invents a new one. Status lookup never marks an order paid or fulfils it.

## HTTP transport and tests

The package supplies Laravel's HTTP client as the published PHP SDK's transport, so `Http::fake()` and `Http::preventStrayRequests()` work in your tests. HTTPS certificate verification stays enabled, redirects are refused, connect/request deadlines are 10/25 seconds, and API bodies are bounded to 256 KiB. There is no configurable alternate API host. Webhook bodies are bounded to 128 KiB.

Install development dependencies and run:

```sh
composer install
composer test
```

Tests use synthetic credentials and fake HTTP responses; no live checkout or fund transfer is required. Release notes record the exact tested Laravel/PHP versions and public-consumer installation checks. Treat this as beta and run checkout, partial/late payment, webhook and atomic-order acceptance tests in your application before production.

## Local package installation

Download the release source ZIP, verify its SHA-256 checksum, extract `paysig-laravel` beside your app, and add this repository to your application's `composer.json`:

```json
{
  "repositories": [{
    "type": "path",
    "url": "../paysig-laravel",
    "options": {"symlink": false, "versions": {"paysig/laravel": "0.1.0-beta.1"}}
  }]
}
```

Then run the same explicit `composer require` command above. Build tools and dependencies may still need Internet access. A local PHP SDK archive can also be supplied using a separate Composer path repository; see the PHP SDK's guide.

Documentation: https://docs.paysig.io/sdks#laravel  
Source and releases: https://github.com/paysig/paysig-laravel  
Support: support@paysig.io
