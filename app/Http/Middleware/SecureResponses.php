<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SecureResponses
{
    public function handle(Request $request, Closure $next): Response
    {
        return $this->protect($request, $next($request));
    }

    public function protect(Request $request, Response $response): Response
    {
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(self)');

        $contentType = strtolower(trim(explode(';', (string) $response->headers->get('Content-Type'))[0]));

        if ($contentType === 'text/html' || $contentType === 'application/xhtml+xml') {
            $response->headers->set('Content-Security-Policy', $this->contentSecurityPolicy($request));
        }

        if ($request->isSecure() && app()->isProduction()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        if ($request->user() !== null || $request->is('api/*', 'settings/*', 'studio/*', 'login', 'register', '*password*', 'email/*', 'livewire/*', 'two-factor-challenge', 'user/*') || $response->getStatusCode() >= 400) {
            $response->headers->set('Cache-Control', 'no-store, private');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Expires', '0');
        }

        return $response;
    }

    private function contentSecurityPolicy(Request $request): string
    {
        $publicSite = $request->routeIs('localized.*');

        // Livewire and Flux still rely on Alpine's dynamic expressions and inline scripts.
        // Marketing pages use bundled JavaScript instead and can deny both.
        $scripts = $publicSite ? ["'self'"] : ["'self'", "'unsafe-inline'", "'unsafe-eval'"];
        $styles = ["'self'", "'unsafe-inline'", 'https://fonts.bunny.net'];
        $connections = ["'self'"];
        $fonts = ["'self'", 'data:', 'https://fonts.bunny.net'];

        if ($request->routeIs('game-dev')) {
            $connections[] = 'https://raw.githubusercontent.com';
        }

        if (app()->isLocal()) {
            // Vite HMR is only available to local development, never production.
            $viteOrigins = ['http://localhost:5173', 'http://127.0.0.1:5173', 'http://[::1]:5173'];
            $scripts = array_merge($scripts, $viteOrigins);
            $styles = array_merge($styles, $viteOrigins);
            $fonts = array_merge($fonts, $viteOrigins);
            $connections = array_merge($connections, $viteOrigins, ['ws://localhost:5173', 'ws://127.0.0.1:5173', 'ws://[::1]:5173']);
        }

        $directives = [
            'default-src' => ["'self'"],
            'base-uri' => ["'none'"],
            'object-src' => ["'none'"],
            'frame-ancestors' => ["'self'"],
            'form-action' => ["'self'"],
            'script-src' => $scripts,
            'style-src' => $styles,
            'font-src' => $fonts,
            'img-src' => ["'self'", 'data:', 'blob:', 'https:'],
            'media-src' => ["'self'", 'blob:', 'https:'],
            'connect-src' => $connections,
            'frame-src' => ['https://www.youtube-nocookie.com', 'https://player.vimeo.com'],
            'worker-src' => ["'self'", 'blob:'],
            'manifest-src' => ["'self'"],
        ];

        return implode('; ', array_map(
            static fn (string $directive, array $sources): string => $directive.' '.implode(' ', $sources),
            array_keys($directives),
            array_values($directives),
        ));
    }
}
