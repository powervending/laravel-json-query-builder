<?php

declare(strict_types = 1);

namespace PowerVending\LaravelApiQueryBuilder\Support;

/**
 * Matching of a column from the request against forbidden column names, the way the database
 * resolves the column.
 *
 * MariaDB and MySQL resolve column names ignoring case, folding letters through their upper case
 * ('PATH' and 'pAth' are 'path', and so is 'pıth' with a dotless i), so the names are compared
 * case-folded. A JSON path ('path->key') still reads the 'path' column, and the '!' marker of the
 * negated relation search ('relation.!column') is not part of the name, so both are looked past.
 * Folding can only reject more names than the database would match, never fewer.
 */
final class ForbiddenColumns
{
    /**
     * @param  array<int|string, mixed>  $forbiddenColumns
     */
    public static function contains(array $forbiddenColumns, string $column): bool
    {
        $column = self::fold(self::columnName($column));

        foreach ($forbiddenColumns as $forbiddenColumn) {
            if (is_string($forbiddenColumn) && self::fold($forbiddenColumn) === $column) {
                return true;
            }
        }

        return false;
    }

    /**
     * The column a request key reads: without the '!' marker and without a JSON path.
     */
    public static function columnName(string $column): string
    {
        $column = str_replace('!', '', $column);
        $jsonPath = strpos($column, '->');

        return trim($jsonPath === false ? $column : substr($column, 0, $jsonPath));
    }

    private static function fold(string $name): string
    {
        return mb_strtolower(mb_strtoupper(trim($name), 'UTF-8'), 'UTF-8');
    }
}
