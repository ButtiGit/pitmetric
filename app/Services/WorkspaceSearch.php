<?php

namespace App\Services;

use App\Models\Championship;
use App\Models\Circuit;
use App\Models\Component;
use App\Models\Configuration;
use App\Models\EventTask;
use App\Models\RaceEvent;
use App\Models\SeasonContract;
use App\Models\Session;
use App\Models\TechnicalSetup;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * @phpstan-type SearchResult array{group: string, label: string, detail: string, url: string}
 */
final class WorkspaceSearch
{
    private const LIMIT = 5;

    public function __construct(private readonly WorkspaceContext $context) {}

    /** @return list<SearchResult> */
    public function search(int $workspaceId, string $term): array
    {
        $pattern = '%'.strtr(mb_strtolower($term), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

        $results = $this->records(Vehicle::class, $workspaceId, $pattern, 'vehicles', 'garage.index', ['name', 'identifier', 'manufacturer', 'model'], 'vehicle', 'identifier');

        if ($this->context->isCoreReady()) {
            $results = [
                ...$results,
                ...$this->records(Component::class, $workspaceId, $pattern, 'components', 'components.index', ['name', 'serial_number', 'manufacturer', 'model'], 'component', 'serial_number'),
                ...$this->records(Configuration::class, $workspaceId, $pattern, 'configurations', 'configurations.index', ['name', 'description'], 'configuration'),
                ...$this->records(Circuit::class, $workspaceId, $pattern, 'circuits', 'circuits.index', ['name', 'country'], 'circuit', 'country'),
            ];
        }

        if ($this->context->isTechnicalSetupReady()) {
            $results = [
                ...$results,
                ...$this->records(TechnicalSetup::class, $workspaceId, $pattern, 'setups', 'setups.index', ['name', 'description'], 'setup'),
                ...$this->sessions($workspaceId, $pattern),
            ];
        }

        if ($this->context->isEventsReady()) {
            $results = [
                ...$results,
                ...$this->records(RaceEvent::class, $workspaceId, $pattern, 'events', 'events.show', ['name', 'championship', 'round_label'], detailColumn: 'start_date'),
            ];

            if (Schema::hasColumn('event_tasks', 'assigned_to')) {
                $results = [...$results, ...$this->records(EventTask::class, $workspaceId, $pattern, 'tasks', 'tasks.index', ['title', 'description'], detailColumn: 'status')];
            }
        }

        if ($this->context->isChampionshipsReady()) {
            $results = [...$results, ...$this->records(Championship::class, $workspaceId, $pattern, 'championships', 'championships.show', ['name'])];
        }

        if ($this->context->isContractsReady()) {
            $results = [...$results, ...$this->records(SeasonContract::class, $workspaceId, $pattern, 'contracts', 'contracts.show', ['season'], detailColumn: 'status')];
        }

        return $results;
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  non-empty-list<string>  $fields
     * @return list<SearchResult>
     */
    private function records(string $modelClass, int $workspaceId, string $pattern, string $group, string $route, array $fields, ?string $anchor = null, ?string $detailColumn = null): array
    {
        $titleColumn = $fields[0];
        $columns = array_values(array_unique(['id', $titleColumn, ...($detailColumn === null ? [] : [$detailColumn])]));
        $records = $modelClass::query()
            ->where('workspace_id', $workspaceId)
            ->where(function ($matches) use ($fields, $pattern): void {
                foreach ($fields as $field) {
                    $sql = match ($field) {
                        'name' => "LOWER(name) LIKE ? ESCAPE '!'",
                        'identifier' => "LOWER(identifier) LIKE ? ESCAPE '!'",
                        'manufacturer' => "LOWER(manufacturer) LIKE ? ESCAPE '!'",
                        'model' => "LOWER(model) LIKE ? ESCAPE '!'",
                        'serial_number' => "LOWER(serial_number) LIKE ? ESCAPE '!'",
                        'description' => "LOWER(description) LIKE ? ESCAPE '!'",
                        'country' => "LOWER(country) LIKE ? ESCAPE '!'",
                        'championship' => "LOWER(championship) LIKE ? ESCAPE '!'",
                        'round_label' => "LOWER(round_label) LIKE ? ESCAPE '!'",
                        'title' => "LOWER(title) LIKE ? ESCAPE '!'",
                        'season' => "LOWER(season) LIKE ? ESCAPE '!'",
                        default => throw new \LogicException('Unsupported workspace search field.'),
                    };
                    $matches->orWhereRaw($sql, [$pattern]);
                }
            })
            ->orderBy($titleColumn)
            ->orderBy('id')
            ->limit(self::LIMIT)
            ->get($columns);

        $results = [];
        foreach ($records as $record) {
            $id = (int) $record->getKey();
            $url = match (true) {
                $anchor !== null => route($route, [], false).'#'.$anchor.'-'.$id,
                $group === 'tasks' => route($route, ['record' => $id, 'bucket' => $this->text($record, 'status')], false).'#team-task-'.$id,
                default => route($route, [$id], false),
            };

            $results[] = [
                'group' => __('workspace-search.groups.'.$group),
                'label' => $this->text($record, $titleColumn),
                'detail' => $detailColumn === null ? '' : $this->text($record, $detailColumn),
                'url' => $url,
            ];
        }

        return $results;
    }

    /** @return list<SearchResult> */
    private function sessions(int $workspaceId, string $pattern): array
    {
        $sessions = Session::query()
            ->where('workspace_id', $workspaceId)
            ->where(function ($matches) use ($pattern, $workspaceId): void {
                $matches->whereRaw("LOWER(session_type) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(notes) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereHas('vehicle', fn ($vehicle) => $vehicle->where('vehicles.workspace_id', $workspaceId)
                        ->whereRaw("LOWER(vehicles.name) LIKE ? ESCAPE '!'", [$pattern]));
            })
            ->with(['vehicle:id,workspace_id,name'])
            ->latest('started_at')
            ->latest('id')
            ->limit(self::LIMIT)
            ->get(['id', 'vehicle_id', 'session_type', 'started_at']);

        $results = [];
        foreach ($sessions as $session) {
            $id = (int) $session->getKey();
            $results[] = [
                'group' => __('workspace-search.groups.sessions'),
                'label' => ($session->vehicle->name ?? __('workspace-search.groups.sessions')).' · '.ucfirst($this->text($session, 'session_type')),
                'detail' => $this->text($session, 'started_at'),
                'url' => route('sessions.index', ['record' => $id], false).'#session-'.$id,
            ];
        }

        return $results;
    }

    private function text(Model $model, string $column): string
    {
        $value = $model->getRawOriginal($column);

        return is_scalar($value) ? (string) $value : '';
    }
}
