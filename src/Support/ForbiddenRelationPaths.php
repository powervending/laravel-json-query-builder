<?php

declare(strict_types = 1);

namespace PowerVending\LaravelApiQueryBuilder\Support;

/**
 * Matching of relation names against forbidden relation paths ('internalRelation', 'company.users').
 *
 * Names are compared ignoring case after normalization, because PHP resolves the method that way:
 * 'TERMINALS', 'terminalS' and 'term-inals' (camel-cased to 'termInals') all call terminals().
 * A dotted path forbids its last relation only when it is reached through the ones before it,
 * so the walk keeps, at each hop, what is left of the paths that started with that hop.
 */
final class ForbiddenRelationPaths
{
    /**
     * Normalize a list of relation paths, dropping the entries that are not usable paths.
     *
     * @param  array<int|string, mixed>  $paths
     * @return array<int, string>
     */
    public static function normalize(array $paths): array
    {
        $normalized = [];

        foreach ($paths as $path) {
            if (!is_string($path)) {
                continue;
            }

            $normalizedPath = self::normalizePath($path);

            if ($normalizedPath !== null) {
                $normalized[] = $normalizedPath;
            }
        }

        return array_values(array_unique($normalized));
    }

    /**
     * Camel-case every segment of a dotted relation path, or null when a segment is not usable.
     */
    public static function normalizePath(string $path): ?string
    {
        $segments = array_values(array_filter(explode('.', trim($path)), fn (string $segment) => trim($segment) !== ''));

        if ($segments === []) {
            return null;
        }

        $normalizedSegments = [];

        foreach ($segments as $segment) {
            $normalizedSegment = RelationMethodNormalizer::normalize($segment);

            if ($normalizedSegment === null) {
                return null;
            }

            $normalizedSegments[] = $normalizedSegment;
        }

        return implode('.', $normalizedSegments);
    }

    /**
     * Whether the normalized paths forbid the relation $name itself, at this hop.
     *
     * @param  array<int, string>  $paths
     */
    public static function forbids(array $paths, string $name): bool
    {
        $name = strtolower($name);

        foreach ($paths as $path) {
            if (!str_contains($path, '.') && strtolower($path) === $name) {
                return true;
            }
        }

        return false;
    }

    /**
     * What is left of the normalized paths once the relation $name is followed:
     * 'company.users' leaves 'users' after 'company'.
     *
     * @param  array<int, string>  $paths
     * @return array<int, string>
     */
    public static function below(array $paths, string $name): array
    {
        $prefix = strtolower($name) . '.';
        $below = [];

        foreach ($paths as $path) {
            if (str_starts_with(strtolower($path), $prefix)) {
                $below[] = substr($path, strlen($prefix));
            }
        }

        return array_values(array_unique($below));
    }
}
