<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class ListSorting
{
    public readonly string $column;

    public readonly string $direction;

    /** Resolve only explicitly supported columns before passing them to SQL. */
    public function __construct(Request $request, array $columns, private readonly string $tieBreaker = 'id')
    {
        $requested = (string) $request->string('sort_by');
        $this->column = in_array($requested, ['created_at', ...$columns], true) ? $requested : 'created_at';
        $this->direction = in_array($request->input('sort_direction'), ['asc', 'desc'], true)
            ? $request->input('sort_direction')
            : 'desc';
    }

    /** Apply ordering before pagination, with a stable order for equal values. */
    public function apply(Builder $query): void
    {
        $query->orderBy($this->column, $this->direction)->orderBy($this->tieBreaker, 'desc');
    }

    public function filters(): array
    {
        return ['sort_by' => $this->column, 'sort_direction' => $this->direction];
    }
}
