<?php

declare(strict_types=1);

return [
    'api_key' => env('PAYSIG_API_KEY'),
    'api_secret' => env('PAYSIG_API_SECRET'),
    'project_id' => env('PAYSIG_PROJECT_ID'),
    'webhook_secret' => env('PAYSIG_WEBHOOK_SECRET'),
];
