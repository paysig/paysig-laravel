<?php

declare(strict_types=1);

namespace PaySig\Laravel\Console;

use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;

trait CheckoutOutput
{
    private function showCheckout(array $checkout, bool $includeUrl = false): void
    {
        $fields = ['id', 'order_reference', 'order_amount_usd', 'status'];
        if ($includeUrl) {
            $fields[] = 'checkout_url';
        }
        $safe = [];
        foreach ($fields as $field) {
            $value = $checkout[$field] ?? ($field === 'order_amount_usd' ? ($checkout['amount_usd'] ?? null) : null);
            $safe[$field] = is_scalar($value) ? substr(preg_replace('/[\x00-\x1f\x7f]/', '', (string) $value), 0, 1000) : null;
        }
        if ($this->option('json')) {
            $this->output->writeln(json_encode($safe, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
            return;
        }
        $rows = [];
        foreach ($safe as $field => $value) {
            $rows[] = [$field, OutputFormatter::escape($value ?? 'Unavailable')];
        }
        $this->table(['Field', 'Value'], $rows);
    }
}
