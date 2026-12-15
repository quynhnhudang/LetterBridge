<?php

declare(strict_types=1);

namespace App\Logging;

use Illuminate\Database\QueryException;

/**
 * What we log when a database query fails.
 *
 * Never the SQL statement, its values or the database's own message: all of
 * them can contain personal data. MySQL's duplicate-key message, for example,
 * repeats the duplicated email address. Only names and codes are kept.
 */
final class QueryFailureContext
{
    /**
     * @return array{exception: class-string, sqlstate: string, driver_code: int|null, table: string|null, constraint: string|null}
     */
    public static function from(QueryException $exception): array
    {
        $errorInfo = $exception->errorInfo ?? [];
        $driverCode = $errorInfo[1] ?? null;

        return [
            'exception' => $exception::class,
            // The five-character SQL standard code, for example 23000 (integrity constraint violation).
            'sqlstate' => (string) ($errorInfo[0] ?? $exception->getCode()),
            // MySQL's own error number, for example 1062 (duplicate entry).
            'driver_code' => is_int($driverCode) ? $driverCode : null,
            // Only the table name after INTO, UPDATE or FROM; the statement itself is not kept.
            'table' => self::firstMatch('/\b(?:into|update|from)\s+`?(\w+)`?/i', $exception->getSql()),
            // Only the key or constraint name from the database's message, never the message itself.
            'constraint' => self::firstMatch("/(?:for key '|CONSTRAINT `)([\\w.]+)/", (string) ($errorInfo[2] ?? '')),
        ];
    }

    private static function firstMatch(string $pattern, string $subject): ?string
    {
        return preg_match($pattern, $subject, $match) === 1 ? $match[1] : null;
    }
}
