<?php

namespace App\Services;

use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use InvalidArgumentException;

final readonly class WorkspaceListFilters
{
    public const LISTS = ['garage.index', 'components.index', 'configurations.index', 'setups.index', 'sessions.index', 'events.index', 'expenses.index'];

    public const VEHICLE_LISTS = ['configurations.index', 'setups.index', 'sessions.index'];

    /** @param  array<int, string>  $expenseCategories */
    public static function forList(Request $request, string $list, array $expenseCategories = []): self
    {
        return match ($list) {
            'garage.index' => new self($request, Vehicle::STATUSES, [
                'name_asc' => ['name' => 'asc'],
                'name_desc' => ['name' => 'desc'],
                'newest' => ['id' => 'desc'],
                'oldest' => ['id' => 'asc'],
            ], 'name_asc'),
            'components.index', 'configurations.index' => new self($request, ['active', 'inactive'], [
                'name_asc' => ['name' => 'asc'],
                'name_desc' => ['name' => 'desc'],
                'newest' => ['id' => 'desc'],
                'oldest' => ['id' => 'asc'],
            ], 'name_asc'),
            'setups.index' => new self($request, ['active', 'inactive'], [
                'vehicle' => ['vehicle_id' => 'asc', 'name' => 'asc'],
                'name_asc' => ['name' => 'asc'],
                'name_desc' => ['name' => 'desc'],
                'newest' => ['id' => 'desc'],
                'oldest' => ['id' => 'asc'],
            ], 'vehicle'),
            'events.index' => new self($request, ['planned', 'active', 'completed', 'cancelled'], [
                'newest' => ['start_date' => 'desc', 'id' => 'desc'],
                'oldest' => ['start_date' => 'asc'],
                'name_asc' => ['name' => 'asc'],
                'name_desc' => ['name' => 'desc'],
            ], 'newest'),
            'expenses.index' => new self($request, $expenseCategories, [
                'newest' => ['occurred_at' => 'desc', 'id' => 'desc'],
                'oldest' => ['occurred_at' => 'asc'],
                'amount_desc' => ['amount_cents' => 'desc'],
                'amount_asc' => ['amount_cents' => 'asc'],
            ], 'newest'),
            'sessions.index' => new self($request, ['practice', 'qualifying', 'heat', 'prefinal', 'final', 'race', 'test'], [
                'newest' => ['started_at' => 'desc', 'id' => 'desc'],
                'oldest' => ['started_at' => 'asc'],
                'laps_desc' => ['completed_laps' => 'desc', 'id' => 'desc'],
            ], 'newest'),
            default => throw new InvalidArgumentException('Unsupported record list.'),
        };
    }

    public string $search;

    public string $filter;

    public string $sort;

    /**
     * @param  array<int, string>  $choices
     * @param  array<string, array<string, 'asc'|'desc'>>  $sorts
     */
    public function __construct(Request $request, public array $choices, public array $sorts, public string $defaultSort)
    {
        $search = $request->query('q');
        $filter = $request->query('filter');
        $sort = $request->query('sort');
        $this->search = is_string($search) ? mb_substr(trim($search), 0, 120) : '';
        $this->filter = is_string($filter) && in_array($filter, $choices, true) ? $filter : '';
        $this->sort = is_string($sort) && array_key_exists($sort, $sorts) ? $sort : $defaultSort;
    }

    /**
     * Only the application supplies columns, relationships and sort directions.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $searchColumns
     * @return Builder<TModel>
     */
    public function apply(Builder $query, array $searchColumns, string $filterColumn): Builder
    {
        if ($this->search !== '') {
            $pattern = '%'.strtr(mb_strtolower($this->search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function (Builder $matches) use ($searchColumns, $pattern): void {
                foreach ($searchColumns as $column) {
                    $separator = strrpos($column, '.');
                    if ($separator === false) {
                        $matches->orWhereRaw($this->searchExpression($column), [$pattern]);
                    } else {
                        $relation = substr($column, 0, $separator);
                        $field = substr($column, $separator + 1);
                        $matches->orWhereHas($relation, fn (Builder $related) => $related->whereRaw($this->searchExpression($field), [$pattern]));
                    }
                }
            });
        }

        if ($this->filter !== '') {
            $query->where($filterColumn, $this->filter);
        }

        foreach ($this->sorts[$this->sort] as $column => $direction) {
            if ($column !== 'id') {
                $query->orderBy($column, $direction);
            }
        }

        return $query->orderBy('id', $this->sorts[$this->sort]['id'] ?? 'asc');
    }

    /** @return literal-string */
    private function searchExpression(string $field): string
    {
        return match ($field) {
            'name' => "LOWER(name) LIKE ? ESCAPE '!'",
            'manufacturer' => "LOWER(manufacturer) LIKE ? ESCAPE '!'",
            'model' => "LOWER(model) LIKE ? ESCAPE '!'",
            'identifier' => "LOWER(identifier) LIKE ? ESCAPE '!'",
            'serial_number' => "LOWER(serial_number) LIKE ? ESCAPE '!'",
            'description' => "LOWER(description) LIKE ? ESCAPE '!'",
            'notes' => "LOWER(notes) LIKE ? ESCAPE '!'",
            'championship' => "LOWER(championship) LIKE ? ESCAPE '!'",
            'round_label' => "LOWER(round_label) LIKE ? ESCAPE '!'",
            'category' => "LOWER(category) LIKE ? ESCAPE '!'",
            default => throw new InvalidArgumentException('Unsupported record search field.'),
        };
    }

    /** @return array<string, string> */
    public function queryParameters(): array
    {
        return array_filter([
            'q' => $this->search,
            'filter' => $this->filter,
            'sort' => $this->sort === $this->defaultSort ? '' : $this->sort,
        ], fn (string $value): bool => $value !== '');
    }

    public function isFiltered(): bool
    {
        return $this->search !== '' || $this->filter !== '';
    }
}
