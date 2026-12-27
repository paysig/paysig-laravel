<?php

declare(strict_types=1);

namespace PaySig\Laravel\Console;

use Illuminate\Console\Command;
use PaySig\Laravel\PaySig;

final class CreateCheckoutCommand extends Command
{
    use CheckoutOutput;

    protected $signature = 'paysig:checkout-create {amount : Trusted USD order total} {reference : Saved order reference} {--idempotency-key= : Stable key already saved for this order} {--json : Output selected checkout fields as JSON}';
    protected $description = 'Create a hosted checkout using a required saved idempotency key';

    public function handle(PaySig $paysig): int
    {
        $key = $this->option('idempotency-key');
        if (!is_string($key) || preg_match('/^[a-zA-Z0-9:_-]{1,100}$/D', $key) !== 1) {
            $this->error('Supply --idempotency-key using the stable key already saved for this order.');
            return self::FAILURE;
        }
        try {
            $checkout = $paysig->createCheckout((string) $this->argument('amount'), (string) $this->argument('reference'), $key);
            $this->showCheckout($checkout, true);
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Could not create checkout. Check the amount, reference, configuration and connection; retry this same order with its saved key.');
            return self::FAILURE;
        }
    }
}
