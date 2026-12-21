<?php

namespace App\Services;

use Sentry\Event;
use Sentry\EventHint;
use Sentry\Severity;

final class SentryEventSanitizer
{
    /**
     * Rebuild instead of trying to redact arbitrary exception messages, SQL,
     * request data, user context, frame arguments, breadcrumbs or log payloads.
     */
    public static function sanitize(Event $event, ?EventHint $hint = null): ?Event
    {
        $exception = $hint?->exception;
        if ($exception === null) {
            return null;
        }

        $type = str_contains($exception::class, '@anonymous') ? 'Throwable' : $exception::class;
        $locations = [];
        $origin = self::sourceLocation($exception->getFile(), $exception->getLine());
        if ($origin !== null) {
            $locations[] = $origin;
        }

        foreach ($exception->getTrace() as $frame) {
            if (count($locations) >= 12) {
                break;
            }
            $location = self::sourceLocation($frame['file'] ?? '', $frame['line'] ?? 0);
            if ($location !== null && ! in_array($location, $locations, true)) {
                $locations[] = $location;
            }
        }

        $primary = $locations[0] ?? 'outside application code';

        return Event::createEvent($event->getId())
            ->setSdkIdentifier($event->getSdkIdentifier())
            ->setSdkVersion($event->getSdkVersion())
            ->setTimestamp($event->getTimestamp())
            ->setLevel(Severity::error())
            ->setEnvironment($event->getEnvironment())
            ->setRelease($event->getRelease())
            ->setMessage($type.' at '.$primary)
            ->setFingerprint(['pitmetric', $type, $primary])
            ->setExtra(['application_code_locations' => $locations]);
    }

    private static function sourceLocation(string $file, int $line): ?string
    {
        $base = base_path().DIRECTORY_SEPARATOR;
        if (! str_starts_with($file, $base)) {
            return null;
        }

        $relative = substr($file, strlen($base));
        if (preg_match('#\A(?:app|bootstrap|routes|config)/[A-Za-z0-9_/-]+\.php\z#D', $relative) !== 1 || $line < 1) {
            return null;
        }

        return $relative.':'.$line;
    }
}
