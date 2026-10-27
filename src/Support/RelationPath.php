<?php

declare(strict_types = 1);

namespace PowerVending\LaravelApiQueryBuilder\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use PowerVending\LaravelApiQueryBuilder\Config\ModelConfig;
use PowerVending\LaravelApiQueryBuilder\Exceptions\InvalidRelationException;

/**
 * A dotted relation path from the request, followed one relation at a time.
 *
 * Each hop must be a relation (RelationGuard) that no forbidden path blocks. At every hop the
 * forbidden paths are the global ones, the current model's own and what is left of the dotted
 * ones that started earlier in the path. Sub-searches and constrained relations run a query of
 * their own, so forbiddenRelationsBelow() hands what is left over to it: 'company.users' cannot
 * be reached by splitting it into search[company][search][users...].
 */
final class RelationPath
{
    private Model $model;

    /** @var array<int, string> */
    private array $forbiddenBelow;

    /** @var array<int, string> */
    private array $names = [];

    /**
     * @param  array<int, string>  $forbiddenRelations  paths relative to $root forbidden by an enclosing query
     */
    private function __construct(Model $root, array $forbiddenRelations)
    {
        $this->model = $root;
        $this->forbiddenBelow = ForbiddenRelationPaths::normalize($forbiddenRelations);
    }

    /**
     * Start an empty path at $root.
     *
     * @param  array<int, string>  $forbiddenRelations  paths relative to $root forbidden by an enclosing query
     */
    public static function from(Model $root, array $forbiddenRelations = []): self
    {
        return new self($root, $forbiddenRelations);
    }

    /**
     * Follow every relation of a dotted path.
     *
     * @param  array<int, string>  $forbiddenRelations  paths relative to $root forbidden by an enclosing query
     *
     * @throws InvalidRelationException
     */
    public static function resolve(Model $root, string $path, array $forbiddenRelations = []): self
    {
        $segments = array_values(array_filter(explode('.', $path), fn (string $segment) => trim($segment) !== ''));

        if ($segments === []) {
            throw new InvalidRelationException("Relation '$path' does not exist on model '" . get_class($root) . "'.");
        }

        $relationPath = self::from($root, $forbiddenRelations);

        foreach ($segments as $segment) {
            $relationPath->through($segment);
        }

        return $relationPath;
    }

    /**
     * Follow one relation of the model the path has reached.
     *
     * A forbidden relation is reported as missing, like one that does not exist.
     *
     * @throws InvalidRelationException
     */
    public function through(string $segment): Relation
    {
        $method = RelationMethodNormalizer::normalize($segment);
        $forbidden = array_merge(
            (new ModelConfig($this->model))->getForbiddenRelations((array) config('api-query-builder.global_forbidden_relations', [])),
            $this->forbiddenBelow
        );

        $name = $method === null || ForbiddenRelationPaths::forbids($forbidden, $method)
            ? null
            : RelationGuard::relationMethodName($this->model, $method);
        $relation = $name === null ? null : RelationGuard::relation($this->model, $name);

        if ($relation === null) {
            throw new InvalidRelationException(
                "Relation '$segment' does not exist on model '" . get_class($this->model) . "'."
            );
        }

        $this->names[] = $name;
        $this->forbiddenBelow = ForbiddenRelationPaths::below($forbidden, $name);
        $this->model = $relation->getRelated();

        return $relation;
    }

    /**
     * The path with each relation's declared method name, for with(), whereHas() and doesntHave().
     */
    public function name(): string
    {
        return implode('.', $this->names);
    }

    /**
     * The model the path leads to.
     */
    public function relatedModel(): Model
    {
        return $this->model;
    }

    /**
     * Forbidden paths that still apply from the related model on, for a query run inside the relation.
     *
     * @return array<int, string>
     */
    public function forbiddenRelationsBelow(): array
    {
        return $this->forbiddenBelow;
    }
}
