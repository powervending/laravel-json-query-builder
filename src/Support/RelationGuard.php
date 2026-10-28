<?php

declare(strict_types = 1);

namespace PowerVending\LaravelApiQueryBuilder\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionType;
use ReflectionUnionType;
use Throwable;

/**
 * Decides, before calling it, whether a method named by the request may be called as a relation.
 *
 * Request input names the methods the package calls ($model->{$name}()), and so does Laravel
 * when it gets those names in with(), whereHas() or doesntHave(). Checking the result after the
 * call is too late: Model::unguard(), save() or SoftDeletes::forceDelete() have already run by
 * then, and under Octane a static flag like unguard() stays set for every later request of the
 * worker. So a method is only called when it is public, non-static, needs no argument and either
 * declares a Relation return type or, untyped, is written in the model class body itself, where
 * the application's own relations live. Untyped methods inherited from a parent class (Eloquent's
 * Model included) or brought by a trait are never called, and neither is any method Eloquent's
 * Model declares itself.
 *
 * Nothing is cached: the names come from the request, so a cache keyed by them would grow
 * without bound in a long-running worker.
 */
final class RelationGuard
{
    /**
     * The method's declared name if it may be called as a relation, null otherwise.
     *
     * PHP resolves method names ignoring case, so 'TERMINALS' gives back 'terminals'.
     * The method is never called here.
     */
    public static function relationMethodName(Model $model, string $method): ?string
    {
        $class = new ReflectionClass($model);

        if ($method === '' || !$class->hasMethod($method)) {
            return null;
        }

        $reflection = $class->getMethod($method);

        if (
            !$reflection->isPublic()
            || $reflection->isStatic()
            || $reflection->isAbstract()
            || $reflection->getNumberOfRequiredParameters() > 0
            || $reflection->getDeclaringClass()->getName() === Model::class
        ) {
            return null;
        }

        $returnType = $reflection->getReturnType();

        if ($returnType !== null) {
            return self::isRelationType($returnType) ? $reflection->getName() : null;
        }

        return self::isWrittenInClassBody($reflection, $class) ? $reflection->getName() : null;
    }

    /**
     * Call the method and return its relation, but only when relationMethodName() accepts it.
     */
    public static function relation(Model $model, string $method): ?Relation
    {
        $name = self::relationMethodName($model, $method);

        if ($name === null) {
            return null;
        }

        try {
            $relation = $model->{$name}();
        } catch (Throwable) {
            return null;
        }

        return $relation instanceof Relation ? $relation : null;
    }

    /**
     * Whether every type the method may return, other than null, is a Relation.
     */
    private static function isRelationType(ReflectionType $type): bool
    {
        $members = $type instanceof ReflectionUnionType ? $type->getTypes() : [$type];
        $hasRelation = false;

        foreach ($members as $member) {
            // Intersection types (and DNF groups) are never what a relation method declares.
            if (!$member instanceof ReflectionNamedType) {
                return false;
            }

            $name = $member->getName();

            if ($name === 'null') {
                continue;
            }

            if ($member->isBuiltin() || in_array(strtolower($name), ['self', 'static', 'parent'], true)) {
                return false;
            }

            if (!is_a($name, Relation::class, true)) {
                return false;
            }

            $hasRelation = true;
        }

        return $hasRelation;
    }

    /**
     * Whether the method's source sits in the model class body itself.
     *
     * Reflection reports a trait's method as declared by the class that uses the trait, so the
     * declaring class alone cannot tell them apart. The method's source location can: a trait
     * method keeps the trait's file and lines, whether the trait is used directly, through
     * another trait or under an alias. A body method that overrides a trait method of the same
     * name is the one PHP calls, and it is accepted.
     */
    private static function isWrittenInClassBody(ReflectionMethod $method, ReflectionClass $class): bool
    {
        if ($method->getDeclaringClass()->getName() !== $class->getName()) {
            return false;
        }

        $file = $method->getFileName();

        return $file !== false
            && $file === $class->getFileName()
            && $method->getStartLine() >= $class->getStartLine()
            && $method->getEndLine() <= $class->getEndLine();
    }
}
