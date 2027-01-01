<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

final readonly class WorkspaceListFilters
{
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
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($this->search)).'%';
            $query->where(function (Builder $matches) use ($searchColumns, $pattern): void {
                foreach ($searchColumns as $column) {
                    $separator = strrpos($column, '.');
                    if ($separator === false) {
                        $matches->orWhereRaw("LOWER({$column}) LIKE ? ESCAPE '!'", [$pattern]);
                    } else {
                        $relation = substr($column, 0, $separator);
                        $field = substr($column, $separator + 1);
                        $matches->orWhereHas($relation, fn (Builder $related) => $related->whereRaw("LOWER({$field}) LIKE ? ESCAPE '!'", [$pattern]));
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

    public function isFiltered(): bool
    {
        return $this->search !== '' || $this->filter !== '';
    }
}
