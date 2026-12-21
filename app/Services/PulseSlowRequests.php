<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Carbon;
use Laravel\Pulse\Recorders\SlowRequests;
use Symfony\Component\HttpFoundation\Response;

final class PulseSlowRequests extends SlowRequests
{
    public function record(Carbon $startedAt, Request $request, Response $response): void
    {
        $route = $request->route();
        $method = $request->method();
        $duration = (int) $startedAt->diffInMilliseconds();

        if (! $route instanceof Route
            || ! in_array($method, ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'], true)
            || $duration < (int) config('pulse.recorders.'.SlowRequests::class.'.threshold')) {
            return;
        }

        $uri = '/'.ltrim($route->uri(), '/');

        if (str_starts_with($uri, '/studio/performance') || in_array($uri, ['/up', '/health/ready'], true)) {
            return;
        }

        // A registered route template is safe to group; never read Livewire
        // snapshot data, actual URLs, query strings, route parameters or users.
        $this->pulse->record(
            type: 'slow_request',
            key: json_encode([$method, $uri, null], JSON_THROW_ON_ERROR),
            value: $duration,
            timestamp: $startedAt,
        )->max()->count();
    }
}
