<?php

declare(strict_types = 1);

namespace PowerVending\LaravelApiQueryBuilder\RequestParameters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use PowerVending\LaravelApiQueryBuilder\Config\ModelConfig;
use PowerVending\LaravelApiQueryBuilder\Exceptions\ApiQueryBuilderException;
use PowerVending\LaravelApiQueryBuilder\Exceptions\InvalidRelationException;
use PowerVending\LaravelApiQueryBuilder\Support\RelationPath;

abstract class AbstractParameter
{
    public Builder     $builder;

    public ModelConfig $modelConfig;

    protected array    $arguments;

    /**
     * Relation paths, relative to the builder's model, that an enclosing query forbids.
     *
     * @var array<int, string>
     */
    protected array    $forbiddenRelations = [];

    /**
     * AbstractParameter constructor.
     *
     * @param  array  $arguments
     * @param  Builder  $builder
     * @param  ModelConfig  $modelConfig
     */
    public function __construct(array $arguments, Builder $builder, ModelConfig $modelConfig)
    {
        $this->arguments = $arguments;
        $this->builder = $builder;
        $this->modelConfig = $modelConfig;
    }

    /**
     * Forbid relation paths, relative to the builder's model, on top of the configured ones.
     *
     * @param  array<int, string>  $relationPaths
     */
    public function forbidRelations(array $relationPaths): static
    {
        $this->forbiddenRelations = $relationPaths;

        return $this;
    }

    /**
     * JSON key by which the parameter will be recognized.
     *
     * @return string
     */
    abstract public static function getParameterName(): string;

    /**
     * Append the query to Eloquent builder.
     *
     * @throws ApiQueryBuilderException
     */
    abstract protected function appendQuery(): void;

    /**
     * @throws ApiQueryBuilderException
     */
    public function run(): void
    {
        $this->areArgumentsValid();
        $this->appendQuery();
    }

    /**
     * Check validity of fetched arguments and throw exception if it fails.
     *
     * @throws ApiQueryBuilderException
     */
    protected function areArgumentsValid(): void
    {
        if (count($this->arguments) < 1) {
            throw new ApiQueryBuilderException("Couldn't get values for '{$this->getParameterName()}'.");
        }

        // Override or extend on child objects if needed
    }

    /**
     * Validate relation path and return it with each relation's declared method name.
     *
     * @throws InvalidRelationException
     */
    protected function assertRelationExists(string $relationPath): string
    {
        return $this->resolveRelationPath($relationPath)->name();
    }

    /**
     * Follow a relation path of the builder's model, rejecting forbidden relations and methods
     * that are not relations.
     *
     * @throws InvalidRelationException
     */
    protected function resolveRelationPath(string $relationPath): RelationPath
    {
        return RelationPath::resolve($this->builder->getModel(), $relationPath, $this->forbiddenRelations);
    }

    /**
     * Resolve one relation of the model, or null when the name is forbidden or is not a relation.
     *
     * The method is only called after RelationGuard accepts it, never to find out what it is.
     */
    protected function resolveRelation(Model $model, string $method): ?Relation
    {
        try {
            return RelationPath::from($model)->through($method);
        } catch (InvalidRelationException) {
            return null;
        }
    }
}
