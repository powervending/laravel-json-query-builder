<?php

declare(strict_types = 1);

namespace PowerVending\LaravelApiQueryBuilder\RequestParameters;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, BelongsToMany, HasMany, HasOneOrMany, MorphMany, MorphOneOrMany, MorphTo, MorphToMany, Relation};
use PowerVending\LaravelApiQueryBuilder\Config\ModelConfig;
use PowerVending\LaravelApiQueryBuilder\Exceptions\{ApiQueryBuilderException, InvalidRelationException};
use PowerVending\LaravelApiQueryBuilder\Support\{ColumnQualifier, ForbiddenColumns, RelationPath};

class OrderByParameter extends AbstractParameter
{
    protected array $joinedRelations = [];

    /**
     * Model behind each table alias this parameter joined, keyed by the lower-cased alias, so a
     * later 'alias.column' entry is checked against that model's forbidden columns.
     *
     * @var array<string, Model>
     */
    protected array $joinedModels = [];

    protected array $joinedPivots = [];

    /**
     * Table names/aliases already taken by the query, so every join we add gets a unique one.
     *
     * @var array<int, string>|null
     */
    protected ?array $usedAliases = null;

    protected bool $didGroupByParentPk = false;

    public static function getParameterName(): string
    {
        return 'order_by';
    }

    /**
     * Arguments arrive raw from the request, so we reject anything that isn't a
     * usable column/direction pair before it reaches the builder. Otherwise a
     * malformed input would surface as a TypeError or an InvalidArgumentException
     * instead of the ApiQueryBuilderException the API already handles.
     *
     * @throws ApiQueryBuilderException
     */
    protected function areArgumentsValid(): void
    {
        parent::areArgumentsValid();

        foreach ($this->arguments as $column => $direction) {
            if (!is_string($direction)) {
                throw new ApiQueryBuilderException(
                    "Parameter '{$this->getParameterName()}' expects column names and directions as strings."
                );
            }

            // A numeric key means the value is the column itself, with the direction defaulted later.
            if (is_numeric($column)) {
                if (trim($direction) === '') {
                    throw new ApiQueryBuilderException(
                        "Parameter '{$this->getParameterName()}' received an empty column name."
                    );
                }

                continue;
            }

            if (trim($column) === '') {
                throw new ApiQueryBuilderException(
                    "Parameter '{$this->getParameterName()}' received an empty column name."
                );
            }

            if (!in_array(strtolower($direction), ['asc', 'desc'], true)) {
                throw new ApiQueryBuilderException(
                    "Parameter '{$this->getParameterName()}' expects the direction of '$column' to be 'asc' or 'desc'."
                );
            }
        }
    }

    /**
     * The consumer's order_by replaces any ordering the query already carries, so a controller
     * may set a default order and still let the request override it instead of appending to it.
     */
    protected function appendQuery(): void
    {
        $this->builder->reorder();

        foreach ($this->arguments as $column => $direction) {
            [$column, $direction] = $this->fallBackToDefaultDirection($column, $direction);

            $this->appendSingle($column, $direction);
        }
    }

    /**
     * If argument is provided as a simple string without direction, we will
     * assume that direction is 'asc'.
     *
     * @param  string|int  $column
     * @param  string  $direction
     * @return array
     */
    protected function fallBackToDefaultDirection(string|int $column, string $direction): array
    {
        if (is_numeric($column)) {
            $column = $direction;
            $direction = 'asc';
        }

        return [$column, $direction];
    }

    /**
     * @throws ApiQueryBuilderException
     */
    protected function appendSingle(string $column, string $direction): void
    {
        // Check if column contains a dot (relation.column or relation.relation.column...)
        if (str_contains($column, '.')) {
            // Already prefixed with the parent table or with a table joined by the query.
            if (ColumnQualifier::isQualifiedWithKnownTable($this->builder, $column)) {
                $this->assertQualifiedColumnIsNotForbidden($column);
                $this->builder->orderBy($column, $direction);
                return;
            }

            $this->appendRelationOrder($column, $direction);
            return;
        }

        $this->assertColumnIsNotForbidden($this->builder->getModel(), $column, $column);
        $this->builder->orderBy(ColumnQualifier::qualify($this->builder, $column), $direction);
    }

    /**
     * Handle ordering by a related column.
     *
     * Every relation of the path and the final column go through the same checks as a search:
     * a forbidden relation is reported as missing, a forbidden column of the related model is
     * rejected. They run before any join is added to the query.
     *
     * @param  string  $column  The column in format "relation.column" or "relation.relation.column"
     * @param  string  $direction  The sort direction
     * @return void
     *
     * @throws ApiQueryBuilderException
     */
    protected function appendRelationOrder(string $column, string $direction): void
    {
        $parts = array_values(array_filter(explode('.', $column), fn ($p) => $p !== ''));

        if (count($parts) < 2) {
            $this->assertColumnIsNotForbidden($this->builder->getModel(), $parts[0] ?? $column, $column);
            $this->builder->orderBy(ColumnQualifier::qualify($this->builder, $column), $direction);
            return;
        }

        $orderColumn = array_pop($parts);
        $relationParts = $parts;
        $rootModel = $this->builder->getModel();

        if ($rootModel === null) {
            throw new ApiQueryBuilderException("Relation '{$relationParts[0]}' does not exist while ordering by '$column'.");
        }

        // A dotted entry in the queried model's own list ('company.name') applies, as in a search.
        $this->assertColumnIsNotForbidden($rootModel, $column, $column);

        $relationPath = RelationPath::from($rootModel, $this->forbiddenRelations);
        $relations = [];

        foreach ($relationParts as $relationPart) {
            $relation = $this->followRelationOrFail($relationPath, $relationPart, $column);
            $relations[$relationPath->name()] = $relation;
        }

        $this->assertColumnIsNotForbidden($relationPath->relatedModel(), $orderColumn, $column);

        $parentAlias = $this->parentAlias();
        $needsGroupBy = false;

        foreach ($relations as $pathKey => $relation) {
            $relatedAlias = $this->joinedRelations[$pathKey] ?? null;

            if (!$relatedAlias) {
                $relatedAlias = $this->reserveAlias($this->relationTable($relation));
                $this->joinRelationInternal($relation, $parentAlias, $relatedAlias, $pathKey);
                $this->joinedRelations[$pathKey] = $relatedAlias;
                $this->joinedModels[strtolower($relatedAlias)] = $relation->getRelated();
            }

            if ($this->isToManyRelation($relation)) {
                $needsGroupBy = true;
            }

            $parentAlias = $relatedAlias;
        }

        $this->ensureSelectParentTable();

        if ($needsGroupBy) {
            $this->ensureGroupByParentPrimaryKey();
        }

        $this->builder->orderBy("$parentAlias.$orderColumn", $direction);
    }

    /**
     * Join a relation by its Relation object, allowing deep chains.
     *
     * This is the extension point for joins: override it to change how a relation
     * is joined for ordering.
     */
    protected function joinRelationInternal(Relation $relation, string $parentAlias, string $relatedAlias, string $pathKey): void
    {
        $this->ensureSelectParentTable();

        if ($relation instanceof MorphTo) {
            throw new ApiQueryBuilderException('Ordering by a MorphTo relation is not supported, since it may point to several tables.');
        }

        $relatedTable = $relation->getRelated()->getTable();
        $relatedFrom = $this->aliasedTable($relatedTable, $relatedAlias);

        if ($relation instanceof BelongsTo) {
            $foreignKey = $relation->getForeignKeyName();
            $ownerKey = $relation->getOwnerKeyName();

            $this->builder->leftJoin(
                $relatedFrom,
                "$parentAlias.$foreignKey",
                '=',
                "$relatedAlias.$ownerKey"
            );

            return;
        }

        if ($relation instanceof HasOneOrMany) {
            $foreignKey = $relation->getForeignKeyName();
            $localKey = $relation->getLocalKeyName();

            $this->builder->leftJoin(
                $relatedFrom,
                function (JoinClause $join) use ($relation, $relatedAlias, $parentAlias, $foreignKey, $localKey) {
                    $join->on("$relatedAlias.$foreignKey", '=', "$parentAlias.$localKey");

                    if ($relation instanceof MorphOneOrMany) {
                        $join->where("$relatedAlias." . $relation->getMorphType(), '=', $relation->getMorphClass());
                    }
                }
            );

            return;
        }

        if ($relation instanceof BelongsToMany) {
            // Join pivot table first, then the related table.
            if (!isset($this->joinedPivots[$pathKey])) {
                $pivotTable = $relation->getTable();
                $pivotAlias = $this->reserveAlias($pivotTable);
                $pivotFrom = $this->aliasedTable($pivotTable, $pivotAlias);

                $parentKey = $relation->getParentKeyName();
                $foreignPivotKey = $relation->getForeignPivotKeyName();

                $this->builder->leftJoin(
                    $pivotFrom,
                    function (JoinClause $join) use ($relation, $pivotAlias, $parentAlias, $foreignPivotKey, $parentKey) {
                        $join->on("$pivotAlias.$foreignPivotKey", '=', "$parentAlias.$parentKey");

                        if ($relation instanceof MorphToMany) {
                            $join->where("$pivotAlias." . $relation->getMorphType(), '=', $relation->getMorphClass());
                        }
                    }
                );

                $this->joinedPivots[$pathKey] = $pivotAlias;
            }

            $relatedKey = $relation->getRelatedKeyName();
            $relatedPivotKey = $relation->getRelatedPivotKeyName();

            $this->builder->leftJoin(
                $relatedFrom,
                "$relatedAlias.$relatedKey",
                '=',
                $this->joinedPivots[$pathKey] . ".$relatedPivotKey"
            );

            return;
        }

        // If you need more relation types, implement them here.
        throw new ApiQueryBuilderException('Unsupported relation type for order_by.');
    }

    /**
     * Whether the relation may return several related rows, requiring a group by on the parent.
     */
    protected function isToManyRelation(Relation $relation): bool
    {
        return $relation instanceof HasMany
            || $relation instanceof MorphMany
            || $relation instanceof BelongsToMany;
    }

    /**
     * Follow one relation of the path or throw an ApiQueryBuilderException.
     *
     * RelationPath only calls the method once RelationGuard accepts it as a relation, and reports
     * a forbidden relation as missing.
     *
     * @throws ApiQueryBuilderException
     */
    protected function followRelationOrFail(RelationPath $relationPath, string $relationPart, string $originalColumn): Relation
    {
        try {
            return $relationPath->through($relationPart);
        } catch (InvalidRelationException) {
            throw new ApiQueryBuilderException("Relation '$relationPart' does not exist while ordering by '$originalColumn'.");
        }
    }

    /**
     * Reject a column forbidden for the model, or one of the global ones when the model is unknown.
     *
     * @throws ApiQueryBuilderException
     */
    protected function assertColumnIsNotForbidden(?Model $model, string $column, string $originalColumn): void
    {
        $globalForbidden = (array) config('api-query-builder.global_forbidden_columns', []);
        $forbidden = $model === null ? $globalForbidden : (new ModelConfig($model))->getForbidden($globalForbidden);

        if (ForbiddenColumns::contains($forbidden, $column)) {
            throw new ApiQueryBuilderException(
                "Ordering by '$originalColumn' field is forbidden. Check the configuration if this is not a desirable behavior."
            );
        }
    }

    /**
     * Check a 'table.column' entry against the model behind the table: the queried model for its
     * own table, the related model for a table this parameter joined. A table the application
     * joined itself has no known model, so only the global list and the queried model's
     * 'table.column' entries apply to it.
     *
     * @throws ApiQueryBuilderException
     */
    protected function assertQualifiedColumnIsNotForbidden(string $column): void
    {
        $rootModel = $this->builder->getModel();
        $separator = strrpos($column, '.');
        $table = strtolower(trim(substr($column, 0, $separator), "`\"[]' "));
        $columnName = substr($column, $separator + 1);

        if ($rootModel !== null) {
            $this->assertColumnIsNotForbidden($rootModel, $column, $column);
        }

        $queriedTable = strtolower((string) ColumnQualifier::tableAlias($this->builder));
        $isQueriedTable = $queriedTable !== '' && ($table === $queriedTable || str_ends_with($queriedTable, '.' . $table));
        $owner = $isQueriedTable ? $rootModel : ($this->joinedModels[$table] ?? null);

        $this->assertColumnIsNotForbidden($owner, $columnName, $column);
    }

    protected function relationTable(Relation $relation): string
    {
        return $relation->getRelated()->getTable();
    }

    /**
     * Table name (or alias) the parent query selects from.
     */
    protected function parentAlias(): string
    {
        return ColumnQualifier::tableAlias($this->builder) ?? $this->builder->getModel()->getTable();
    }

    /**
     * Reserve a unique table alias so the same table can be joined more than once
     * (self relations, or two relations pointing to the same table) without ambiguity.
     */
    protected function reserveAlias(string $table): string
    {
        if ($this->usedAliases === null) {
            $this->usedAliases = array_map('strtolower', ColumnQualifier::knownTableAliases($this->builder));
        }

        $alias = $table;
        $suffix = 1;

        while (in_array(strtolower($alias), $this->usedAliases, true)) {
            $alias = $table . '_' . (++$suffix);
        }

        $this->usedAliases[] = strtolower($alias);

        return $alias;
    }

    /**
     * Build the 'from' fragment for a join, aliasing it only when needed.
     */
    protected function aliasedTable(string $table, string $alias): string
    {
        return $alias === $table ? $table : "$table as $alias";
    }

    /**
     * Ensure that we select parent table columns when joining.
     *
     * @return void
     */
    protected function ensureSelectParentTable(): void
    {
        $query = $this->builder->getQuery();
        $parentTable = $this->parentAlias();

        // If no columns are selected yet, select all from parent table
        if (is_null($query->columns)) {
            $this->builder->select("$parentTable.*");
            return;
        }

        // If columns are already selected, we need to qualify them to avoid ambiguity
        $qualifiedColumns = [];

        foreach ($query->columns as $column) {
            $qualifiedColumns[] = ColumnQualifier::qualifyForSelect($column, $parentTable);
        }

        // Replace the columns with qualified versions
        $query->columns = $qualifiedColumns;
    }

    protected function ensureGroupByParentPrimaryKey(): void
    {
        if ($this->didGroupByParentPk) {
            return;
        }

        $parentModel = $this->builder->getModel();
        $parentTable = $this->parentAlias();
        $parentPk = $parentModel->getKeyName();

        $this->builder->groupBy("$parentTable.$parentPk");
        $this->didGroupByParentPk = true;
    }
}
