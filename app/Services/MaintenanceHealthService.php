<?php

namespace App\Services;

use App\Models\ComponentTracker;
use App\Models\MaintenanceSchedule;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

class MaintenanceHealthService
{
    public function __construct(private readonly ComponentUsageCalculator $usageCalculator) {}

    /**
     * @param  Collection<int, MaintenanceSchedule>  $schedules
     * @return array{
     *     states: array<int, array{used: int, lifetime: int, status: string, remaining: int}>,
     *     summary: array{ok: int, due_soon: int, overdue: int, untracked: int, attention: int}
     * }
     */
    public function snapshot(Collection $schedules): array
    {
        (new EloquentCollection($schedules->all()))->loadMissing('tracker');
        $trackers = $schedules
            ->map(fn (MaintenanceSchedule $schedule): ComponentTracker => $schedule->tracker)
            ->unique('id')
            ->values();
        $totals = $this->usageCalculator->snapshot($trackers);

        $states = [];
        $summary = [
            'ok' => 0,
            'due_soon' => 0,
            'overdue' => 0,
            'untracked' => 0,
            'attention' => 0,
        ];

        foreach ($schedules as $schedule) {
            $total = $totals[$schedule->component_tracker_id];
            $used = $total['used'];
            $status = $this->usageCalculator->statusForUsage(
                $schedule->tracker,
                $used,
                $schedule->interval_value,
                $schedule->warning_value,
            );

            $states[$schedule->getKey()] = [
                'used' => $used,
                'lifetime' => $total['lifetime'],
                'status' => $status,
                'remaining' => $schedule->interval_value - $used,
            ];

            if (array_key_exists($status, $summary)) {
                $summary[$status]++;
            }

            if (in_array($status, ['due_soon', 'overdue'], true)) {
                $summary['attention']++;
            }
        }

        return [
            'states' => $states,
            'summary' => $summary,
        ];
    }
}
