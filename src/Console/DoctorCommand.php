<?php

declare(strict_types=1);

namespace PaySig\Laravel\Console;

use Illuminate\Console\Command;
use PaySig\Laravel\Configuration;

final class DoctorCommand extends Command
{
    protected $signature = 'paysig:doctor';
    protected $description = 'Check local PaySig configuration without sending requests or displaying credentials';

    public function handle(Configuration $configuration): int
    {
        $checks = $configuration->checks();
        $rows = [];
        foreach ($checks as $label => $valid) {
            $rows[] = [$label, $valid ? 'OK' : 'Missing or invalid'];
        }
        $this->table(['Configuration', 'Status'], $rows);
        $this->line('Local checks only; no network request or checkout was created.');

        return in_array(false, $checks, true) ? self::FAILURE : self::SUCCESS;
    }
}
