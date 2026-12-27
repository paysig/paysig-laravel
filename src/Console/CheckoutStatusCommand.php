<?php

declare(strict_types=1);

namespace PaySig\Laravel\Console;

use Illuminate\Console\Command;
use PaySig\Laravel\PaySig;

final class CheckoutStatusCommand extends Command
{
    use CheckoutOutput;

    protected $signature = 'paysig:checkout-status {checkout : Saved checkout UUID} {--json : Output selected checkout fields as JSON}';
    protected $description = 'Read checkout status without changing an invoice or fulfilling an order';

    public function handle(PaySig $paysig): int
    {
        try {
            $checkout = $paysig->getCheckout((string) $this->argument('checkout'));
            $this->showCheckout($checkout);
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Could not read checkout status. Check its ID, configuration and connection.');
            return self::FAILURE;
        }
    }
}
