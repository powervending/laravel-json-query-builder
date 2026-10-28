<?php

declare(strict_types = 1);

namespace PowerVending\LaravelApiQueryBuilder\Tests\Unit\Support;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PowerVending\LaravelApiQueryBuilder\Support\RelationGuard;
use PowerVending\LaravelApiQueryBuilder\Tests\Fixtures\DeviceModel;
use PowerVending\LaravelApiQueryBuilder\Tests\TestCase;

class RelationGuardTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        DeviceModel::$calls = [];
    }

    public static function callableRelations(): array
    {
        return [
            'untyped, in the class body' => ['company', 'company'],
            'typed, in the class body' => ['tenant', 'tenant'],
            'nullable type' => ['nullableTenant', 'nullableTenant'],
            'union of relation types' => ['companyOrTenant', 'companyOrTenant'],
            'typed, from a trait' => ['traitTenant', 'traitTenant'],
            'typed, inherited from the parent class' => ['parentTenant', 'parentTenant'],
            'untyped body method overriding a trait method' => ['overriddenInBody', 'overriddenInBody'],
            'name in another case' => ['COMPANY', 'company'],
        ];
    }

    #[Test]
    #[DataProvider('callableRelations')]
    public function accepts_relation_methods_and_returns_their_declared_name(string $method, string $declaredName)
    {
        $this->assertSame($declaredName, RelationGuard::relationMethodName(new DeviceModel(), $method));
        $this->assertInstanceOf(BelongsTo::class, RelationGuard::relation(new DeviceModel(), $method));
    }

    public static function methodsNeverCalled(): array
    {
        return [
            'untyped, from a trait' => ['traitCompany'],
            'untyped, from a trait used by a trait' => ['nestedTraitCompany'],
            'untyped, from a trait under an alias' => ['aliasedSideEffect'],
            'untyped, inherited from the parent class' => ['parentCompany'],
            'untyped, inherited, with a side effect' => ['parentSideEffect'],
            'typed with a non-relation type' => ['typedNonRelation'],
            'typed as self' => ['typedSelf'],
            'with a required parameter' => ['companiesFor'],
            'static' => ['staticSideEffect'],
            'protected' => ['protectedCompany'],
            'missing' => ['doesNotExist'],
            'empty' => [''],
            'Eloquent static method' => ['unguard'],
            'Eloquent static method in another case' => ['UNGUARD'],
            'Eloquent instance method' => ['save'],
            'Eloquent relation builder with optional arguments' => ['morphTo'],
            'SoftDeletes method' => ['forceDelete'],
            'SoftDeletes method in another case' => ['RESTORE'],
        ];
    }

    #[Test]
    #[DataProvider('methodsNeverCalled')]
    public function rejects_methods_that_are_not_relations_without_calling_them(string $method)
    {
        $model = new DeviceModel();

        $this->assertNull(RelationGuard::relationMethodName($model, $method));
        $this->assertNull(RelationGuard::relation($model, $method));
        $this->assertSame([], DeviceModel::$calls);
        $this->assertFalse(DeviceModel::isUnguarded());
        $this->assertFalse($model->exists);
    }

    #[Test]
    public function returns_null_when_an_untyped_body_method_does_not_return_a_relation()
    {
        $this->assertSame('label', RelationGuard::relationMethodName(new DeviceModel(), 'label'));
        $this->assertNull(RelationGuard::relation(new DeviceModel(), 'label'));
    }
}
