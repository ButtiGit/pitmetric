<?php

namespace App\Services;

final class WorkspaceRoleGuide
{
    /** @return array{role: string, steps: list<array{key: string, route: string}>}|null */
    public function forRole(?string $role, bool $technicalReady, bool $eventsReady, bool $teamReady): ?array
    {
        $steps = match ($role) {
            'owner' => [
                ['key' => 'configure_team', 'route' => 'team.index'],
                ['key' => 'register_vehicle', 'route' => 'garage.index'],
                ['key' => 'prepare_build', 'route' => 'configurations.index'],
                ['key' => 'review_readiness', 'route' => 'control-center.index'],
            ],
            'manager' => [
                ['key' => 'configure_team', 'route' => 'team.index'],
                ['key' => 'plan_weekend', 'route' => 'events.index'],
                ['key' => 'assign_tasks', 'route' => 'tasks.index'],
                ['key' => 'track_costs', 'route' => 'expenses.index'],
            ],
            'mechanic_engineer' => [
                ['key' => 'register_components', 'route' => 'components.index'],
                ['key' => 'prepare_build', 'route' => 'configurations.index'],
                ['key' => 'prepare_setup', 'route' => 'setups.index'],
                ['key' => 'record_maintenance', 'route' => 'maintenance.index'],
                ['key' => 'record_session', 'route' => 'sessions.index'],
            ],
            'driver' => [
                ['key' => 'review_weekend', 'route' => 'events.index'],
                ['key' => 'review_sessions', 'route' => 'sessions.index'],
                ['key' => 'review_timing', 'route' => 'timing.index'],
                ['key' => 'review_telemetry', 'route' => 'telemetry.index'],
            ],
            'viewer' => [
                ['key' => 'review_garage', 'route' => 'garage.index'],
                ['key' => 'review_weekend', 'route' => 'events.index'],
                ['key' => 'review_sessions', 'route' => 'sessions.index'],
                ['key' => 'review_maintenance', 'route' => 'maintenance.index'],
            ],
            default => [],
        };

        if ($role === null || $steps === []) {
            return null;
        }

        $available = array_values(array_filter($steps, fn (array $step): bool => match ($step['route']) {
            'team.index' => $teamReady,
            'control-center.index' => $teamReady && $eventsReady,
            'events.index', 'tasks.index', 'expenses.index' => $eventsReady,
            'sessions.index', 'setups.index', 'timing.index', 'telemetry.index' => $technicalReady,
            default => true,
        }));

        if ($available === []) {
            $available[] = ['key' => 'review_garage', 'route' => 'garage.index'];
        }

        return ['role' => $role, 'steps' => $available];
    }
}
