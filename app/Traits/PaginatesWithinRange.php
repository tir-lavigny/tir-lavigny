<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

trait PaginatesWithinRange
{
    /**
     * Paginate the query, falling back to the last page when the requested one
     * no longer exists (e.g. after removing the only item of the last page).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return LengthAwarePaginator<int, TModel>
     */
    protected function paginateWithinRange(Builder $query, int $perPage, string $pageName = 'page'): LengthAwarePaginator
    {
        $paginator = $query->paginate($perPage, ['*'], $pageName);

        if ($paginator->currentPage() <= $paginator->lastPage()) {
            return $paginator;
        }

        return $query->paginate($perPage, ['*'], $pageName, $paginator->lastPage());
    }
}
