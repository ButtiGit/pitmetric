<?php

use App\Services\PulseSlowQueries;
use App\Services\PulseSlowRequests;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Auth\Middleware\RequirePassword;
use Laravel\Pulse\Http\Middleware\Authorize;
use Laravel\Pulse\Recorders;

return [
    'domain' => null,
    'path' => 'studio/performance',
    'enabled' => (bool) env('PULSE_ENABLED', false),

    'storage' => [
        'driver' => 'database',
        'trim' => ['keep' => '7 days'],
        'database' => ['connection' => null, 'chunk' => 1000],
    ],

    'ingest' => [
        'driver' => 'storage',
        'buffer' => 5000,
        'trim' => ['lottery' => [1, 1000], 'keep' => '7 days'],
    ],

    'cache' => null,

    'middleware' => [
        'web',
        Authenticate::class,
        EnsureEmailIsVerified::class,
        Authorize::class,
        RequirePassword::class,
    ],

    // The top-level recorder list replaces Pulse's defaults. Do not enable
    // raw SQL, URLs, exception messages, user activity or cache key recording.
    'recorders' => [
        Recorders\Servers::class => [
            'server_name' => 'PitMetric web',
            'directories' => ['/'],
        ],
        Recorders\Queues::class => [
            'sample_rate' => 1,
            'ignore' => [],
        ],
        Recorders\SlowJobs::class => [
            'sample_rate' => 1,
            'threshold' => 1000,
            'ignore' => [],
        ],
        // The vendor cards use these thresholds; the original recorders stay disabled.
        Recorders\SlowQueries::class => [
            'enabled' => false,
            'sample_rate' => 1,
            'threshold' => 250,
        ],
        Recorders\SlowRequests::class => [
            'enabled' => false,
            'sample_rate' => 1,
            'threshold' => 1000,
        ],
        PulseSlowQueries::class => [],
        PulseSlowRequests::class => [],
    ],
];
