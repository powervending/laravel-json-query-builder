<?php

declare(strict_types = 1);

namespace PowerVending\LaravelApiQueryBuilder\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;
use PowerVending\LaravelApiQueryBuilder\Config\ModelConfig;
use PowerVending\LaravelApiQueryBuilder\Exceptions\InvalidRelationException;
use PowerVending\LaravelApiQueryBuilder\Http\Requests\SchemaRequest;
use PowerVending\LaravelApiQueryBuilder\Schema\QueryBuilderSchema;
use PowerVending\LaravelApiQueryBuilder\Support\{RelationGuard, RelationMethodNormalizer};
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class SchemaController
{
    public function show(SchemaRequest $request, string $resource): JsonResponse
    {
        $resource_models = Config::get('api-query-builder.resource_models', []);

        throw_if(
            !isset($resource_models[$resource]),
            NotFoundHttpException::class,
        );

        $model_class = $resource_models[$resource];
        $model = app($model_class);

        $default_relations = $this->discoverModelRelations($model);
        $requested_relations = $request->input('relations', []);

        $relations = $this->mergeAndExpandRelations($model, $default_relations, $requested_relations);

        $schema = QueryBuilderSchema::forModel($model, $relations);
        $schema['relations'] = $this->sortRelationNodesRecursively($schema['relations'] ?? []);

        return response()->json($schema);
    }

    private function sortRelationNodesRecursively(array $relations): array
    {
        if ($relations === []) {
            return $relations;
        }

        ksort($relations);

        foreach ($relations as $relation_name => $relation_schema) {
            if (!is_array($relation_schema)) {
                continue;
            }

            $relation_schema['relations'] = $this->sortRelationNodesRecursively(
                is_array($relation_schema['relations'] ?? null) ? $relation_schema['relations'] : []
            );

            $relations[$relation_name] = $relation_schema;
        }

        return $relations;
    }

    private function discoverModelRelations(Model $model): array
    {
        $relations = [];
        $reflection = new \ReflectionClass($model);
        $modelConfig = new ModelConfig($model);
        $globalForbiddenRelations = Config::get('api-query-builder.global_forbidden_relations', []);

        foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if (
                $method->isStatic()
                || $method->getDeclaringClass()->getName() !== get_class($model)
                || str_starts_with($method->getName(), '_')
                || $modelConfig->isRelationForbidden($method->getName(), $globalForbiddenRelations)
            ) {
                continue;
            }

            // Only relation methods are called: a trait's restore() or forceDelete() would run otherwise.
            if (RelationGuard::relation($model, $method->getName()) !== null) {
                $relations[] = Str::snake($method->getName());
            }
        }

        return array_values(array_unique($relations));
    }

    private function mergeAndExpandRelations(Model $model, array $default_relations, array $requested_relations): array
    {
        $relations = $this->normalizeRelationPaths($default_relations);

        foreach ($this->normalizeRelationPaths($requested_relations) as $relation_path) {
            $relations[] = $relation_path;

            foreach ($this->buildPathPrefixes($relation_path) as $prefix) {
                $related_model = $this->resolveRelationPathModel($model, $prefix);

                if ($related_model === null) {
                    throw new InvalidRelationException(
                        "Relation '$prefix' does not exist on model '" . get_class($model) . "'."
                    );
                }

                foreach ($this->discoverModelRelations($related_model) as $child_relation) {
                    $relations[] = $prefix . '.' . $child_relation;
                }
            }
        }

        return $this->normalizeRelationPaths($relations);
    }

    private function buildPathPrefixes(string $path): array
    {
        $segments = array_values(array_filter(explode('.', $path), fn (string $segment) => $segment !== ''));
        $prefixes = [];

        for ($i = 0; $i < count($segments); $i++) {
            $prefixes[] = implode('.', array_slice($segments, 0, $i + 1));
        }

        return $prefixes;
    }

    private function resolveRelationPathModel(Model $model, string $path): ?Model
    {
        $segments = array_values(array_filter(explode('.', $path), fn (string $segment) => $segment !== ''));

        if ($segments === []) {
            return null;
        }

        $current_model = $model;
        $globalForbiddenRelations = Config::get('api-query-builder.global_forbidden_relations', []);

        foreach ($segments as $segment) {
            $method = RelationMethodNormalizer::normalize($segment);
            $modelConfig = new ModelConfig($current_model);

            $relation = $method === null || $modelConfig->isRelationForbidden($method, $globalForbiddenRelations)
                ? null
                : RelationGuard::relation($current_model, $method);

            if ($relation === null) {
                return null;
            }

            $current_model = $relation->getRelated();
        }

        return $current_model;
    }

    private function normalizeRelationPaths(array $relations): array
    {
        $normalized = [];

        foreach ($relations as $relation) {
            if (!is_string($relation)) {
                continue;
            }

            $relation = trim($relation);

            if ($relation === '') {
                continue;
            }

            $normalized[] = $relation;
        }

        return array_values(array_unique($normalized));
    }
}
