<?php

namespace App\Traits;

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Pdo\Sqlite;

trait SearchesAccentInsensitively
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<int, string>  $columns
     */
    protected function whereAccentInsensitiveLike(Builder $query, array $columns, ?string $search): void
    {
        $search = trim((string) $search);

        if ($search === '') {
            return;
        }

        $driver = $this->driverName($query);
        $term = $driver === 'sqlite' ? Str::lower(Str::ascii($search)) : $search;

        $this->registerSqliteUnaccent($query);

        $query->where(function (Builder $query) use ($columns, $driver, $term): void {
            foreach ($columns as $column) {
                $query->orWhere(new Expression($this->accentInsensitiveExpression($column, $driver)), 'LIKE', "%{$term}%");
            }
        });
    }

    /**
     * Every word must be found in one of the columns, so that a full name matches the first and last
     * name columns, in any order.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<int, string>  $columns
     */
    protected function whereEveryWordAccentInsensitiveLike(Builder $query, array $columns, ?string $search): void
    {
        foreach (Str::of((string) $search)->squish()->explode(' ') as $word) {
            $this->whereAccentInsensitiveLike($query, $columns, $word);
        }
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<int, string>  $columns
     */
    protected function orderByAccentInsensitive(Builder $query, array $columns): void
    {
        $driver = $this->driverName($query);

        $this->registerSqliteUnaccent($query);

        foreach ($columns as $column) {
            $query->orderBy(new Expression($this->accentInsensitiveExpression($column, $driver)));
        }
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    private function driverName(Builder $query): ?string
    {
        $connection = $query->getConnection();

        return $connection instanceof Connection ? $connection->getDriverName() : null;
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    private function registerSqliteUnaccent(Builder $query): void
    {
        $connection = $query->getConnection();

        if (! $connection instanceof Connection || $connection->getDriverName() !== 'sqlite') {
            return;
        }

        $pdo = $connection->getPdo();

        if ($pdo instanceof Sqlite) {
            $pdo->createFunction(
                'unaccent',
                fn (?string $value): ?string => $value === null ? null : Str::lower(Str::ascii($value)),
                1,
            );
        }
    }

    /**
     * @return literal-string
     */
    private function accentInsensitiveExpression(string $column, ?string $driver): string
    {
        return match ($column) {
            'first_name' => $driver === 'sqlite' ? 'unaccent(first_name)' : 'first_name COLLATE utf8mb4_unicode_ci',
            'last_name' => $driver === 'sqlite' ? 'unaccent(last_name)' : 'last_name COLLATE utf8mb4_unicode_ci',
            'name' => $driver === 'sqlite' ? 'unaccent(name)' : 'name COLLATE utf8mb4_unicode_ci',
            'organization_name' => $driver === 'sqlite' ? 'unaccent(organization_name)' : 'organization_name COLLATE utf8mb4_unicode_ci',
            'recipient_name' => $driver === 'sqlite' ? 'unaccent(recipient_name)' : 'recipient_name COLLATE utf8mb4_unicode_ci',
            'subject' => $driver === 'sqlite' ? 'unaccent(subject)' : 'subject COLLATE utf8mb4_unicode_ci',
            'title' => $driver === 'sqlite' ? 'unaccent(title)' : 'title COLLATE utf8mb4_unicode_ci',
            'email' => $driver === 'sqlite' ? 'unaccent(email)' : 'email COLLATE utf8mb4_unicode_ci',
            default => throw new InvalidArgumentException("Unsupported accent-insensitive column [{$column}]."),
        };
    }
}
