<?php

declare(strict_types=1);

namespace PaySig\Laravel;

use Illuminate\Contracts\Config\Repository;
use PaySig\Laravel\Exceptions\ConfigurationException;

final class Configuration
{
    public function __construct(private Repository $config) {}

    /** Values are intentionally absent from diagnostics. */
    public function checks(): array
    {
        $key = $this->config->get('paysig.api_key');
        $secret = $this->config->get('paysig.api_secret');
        $project = $this->config->get('paysig.project_id');
        $webhook = $this->config->get('paysig.webhook_secret');

        return [
            'API key format' => is_string($key) && preg_match('/^ps_pk_[a-f0-9]{48}$/D', $key) === 1,
            'API secret' => is_string($secret) && strlen($secret) >= 16,
            'Project ID' => is_string($project) && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $project) === 1,
            'Webhook signing secret' => is_string($webhook) && strlen($webhook) >= 16,
        ];
    }

    public function apiCredentials(): array
    {
        $checks = $this->checks();
        if (!$checks['API key format'] || !$checks['API secret']) {
            throw new ConfigurationException('Configure the PaySig API key and secret on your server.');
        }

        return [$this->config->get('paysig.api_key'), $this->config->get('paysig.api_secret')];
    }

    public function webhookCredentials(): array
    {
        $checks = $this->checks();
        if (!$checks['Project ID'] || !$checks['Webhook signing secret']) {
            throw new ConfigurationException('Configure the PaySig project ID and webhook signing secret.');
        }

        return [$this->config->get('paysig.webhook_secret'), $this->config->get('paysig.project_id')];
    }
}
