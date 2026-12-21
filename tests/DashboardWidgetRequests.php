<?php

namespace Tests;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Testing\TestResponse;
use RuntimeException;

final class DashboardWidgetRequests
{
    public static function snapshot(TestResponse $page): string
    {
        $document = new DOMDocument;
        $document->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $node = (new DOMXPath($document))->query('//*[@data-pm-dashboard-widgets]')->item(0);

        if (! $node instanceof DOMElement || ! $node->hasAttribute('wire:snapshot')) {
            throw new RuntimeException('Dashboard widget snapshot not found.');
        }

        return $node->getAttribute('wire:snapshot');
    }

    /** @param  array<string, mixed>  $updates */
    public static function payload(string $snapshot, string $island, string $method = '__lazyLoadIsland', array $updates = []): array
    {
        return ['components' => [[
            'snapshot' => $snapshot,
            'updates' => $updates,
            'calls' => [[
                'path' => '',
                'method' => $method,
                'params' => [],
                'metadata' => ['island' => ['name' => $island, 'mode' => 'morph']],
            ]],
        ]]];
    }

    public static function fragment(TestResponse $response): string
    {
        $response->assertOk()->assertJsonCount(1, 'components.0.effects.islandFragments');

        return $response->json('components.0.effects.islandFragments.0');
    }
}
