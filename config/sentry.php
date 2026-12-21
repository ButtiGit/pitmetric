<?php

use App\Services\SentryEventSanitizer;

return [
    'dsn' => env('SENTRY_LARAVEL_DSN'),
    'environment' => env('APP_ENV', 'production'),
    'release' => env('SENTRY_RELEASE'),
    'sample_rate' => 1.0,
    'enable_tracing' => false,
    'traces_sample_rate' => 0.0,
    'profiles_sample_rate' => 0.0,
    'enable_logs' => false,
    'enable_metrics' => false,
    'send_default_pii' => false,
    'send_client_reports' => false,
    'max_request_body_size' => 'none',
    'http_connect_timeout' => 1.0,
    'http_timeout' => 2.0,
    'before_send' => [SentryEventSanitizer::class, 'sanitize'],
    'ignore_transactions' => ['/up', '/health/ready'],
    'breadcrumbs' => [
        'logs' => false,
        'cache' => false,
        'livewire' => false,
        'sql_queries' => false,
        'sql_bindings' => false,
        'queue_info' => false,
        'command_info' => false,
        'http_client_requests' => false,
        'notifications' => false,
    ],
    'crons' => ['monitor_scheduled_tasks' => false],
    'tracing' => ['default_integrations' => false],
];
