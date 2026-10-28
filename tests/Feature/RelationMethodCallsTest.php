<?php

declare(strict_types = 1);

namespace PowerVending\LaravelApiQueryBuilder\Tests\Feature;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Event, Schema};
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PowerVending\LaravelApiQueryBuilder\Exceptions\{ApiQueryBuilderException, InvalidRelationException};
use PowerVending\LaravelApiQueryBuilder\Schema\QueryBuilderSchema;
use PowerVending\LaravelApiQueryBuilder\Tests\DatabaseTestCase;
use PowerVending\LaravelApiQueryBuilder\Tests\Fixtures\DeviceModel;

/**
 * A relation name in the request must never run a model method that is not a relation:
 * not Eloquent's static switches (unguard() would stay on for the whole Octane worker),
 * not its writes (save(), restore()...), not the application's own methods.
 */
class RelationMethodCallsTest extends DatabaseTestCase
{
    /** @var array<int, string> */
    protected array $modelEvents = [];

    public function setUp(): void
    {
        parent::setUp();

        Schema::create('devices', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->unsignedInteger('company_id')->nullable();
            $table->unsignedInteger('tenant_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        DB::table('devices')->insert(['name' => 'existing']);

        DeviceModel::$calls = [];
        $this->modelEvents = [];

        Event::listen('eloquent.*: ' . DeviceModel::class, function (string $event) {
            if (!str_starts_with($event, 'eloquent.booting') && !str_starts_with($event, 'eloquent.booted')) {
                $this->modelEvents[] = $event;
            }
        });

        // A listener of its own, which flushEventListeners() would drop.
        DeviceModel::saving(fn () => null);
    }

    public function tearDown(): void
    {
        // Undo whatever a failing case switched, so it cannot leak into the next tests.
        Model::reguard();
        Model::preventLazyLoading(false);
        Model::setEventDispatcher($this->app['events']);
        Model::setConnectionResolver($this->app['db']);

        parent::tearDown();
    }

    /**
     * @return array<string, array{Closure(string): array}>
     */
    protected static function entryPoints(): array
    {
        return [
            'relations' => [fn (string $name) => ['relations' => [$name]]],
            'relations with constraints' => [fn (string $name) => ['relations' => [[$name => ['search' => ['id' => 'EQ:1']]]]]],
            'nested relation' => [fn (string $name) => ['relations' => ["company.$name"]]],
            'doesnt_have_relations' => [fn (string $name) => ['doesnt_have_relations' => [$name]]],
            'search sub-search' => [fn (string $name) => ['search' => [$name => ['search' => ['id' => 'EQ:1']]]]],
            'search dot notation' => [fn (string $name) => ['search' => ["$name.id" => 'EQ:1']]],
            'order_by' => [fn (string $name) => ['order_by' => ["$name.id" => 'asc']]],
        ];
    }

    /**
     * @return array<int, string>
     */
    protected static function methodsThatAreNotRelations(): array
    {
        return [
            'unguard',
            'UNGUARD',
            'preventLazyLoading',
            'unsetEventDispatcher',
            'flushEventListeners',
            'unsetConnectionResolver',
            'save',
            'touch',
            'push',
            'delete',
            'restore',
            'forceDelete',
            'traitCompany',
            'nestedTraitCompany',
            'aliasedSideEffect',
            'parentCompany',
            'parentSideEffect',
            'staticSideEffect',
            'typedNonRelation',
        ];
    }

    public static function requestsNamingMethodsThatAreNotRelations(): iterable
    {
        foreach (static::entryPoints() as $entryPoint => [$input]) {
            foreach (static::methodsThatAreNotRelations() as $method) {
                yield "$entryPoint: $method" => [$input($method)];
            }
        }
    }

    #[Test]
    #[DataProvider('requestsNamingMethodsThatAreNotRelations')]
    public function rejects_the_name_without_running_the_method(array $input)
    {
        $dispatcher = Model::getEventDispatcher();
        $rejected = null;

        try {
            DeviceModel::requestQuery($input)->get();
        } catch (ApiQueryBuilderException $exception) {
            $rejected = $exception;
        }

        $this->assertNotNull($rejected, 'The request should be rejected.');
        $this->assertFalse(Model::isUnguarded());
        $this->assertFalse(Model::preventsLazyLoading());
        $this->assertSame($dispatcher, Model::getEventDispatcher());
        $this->assertTrue($dispatcher->hasListeners('eloquent.saving: ' . DeviceModel::class));
        $this->assertNotNull(Model::getConnectionResolver());
        $this->assertSame([], $this->modelEvents);
        $this->assertSame([], DeviceModel::$calls);
        $this->assertSame(1, DB::table('devices')->count());
        $this->assertNull(DB::table('devices')->value('deleted_at'));
    }

    #[Test]
    public function still_loads_and_filters_by_the_relations_the_rule_accepts()
    {
        $query = DeviceModel::requestQuery([
            'relations' => ['company', 'tenant', 'traitTenant', 'parentTenant', 'overriddenInBody'],
            'search' => ['company.name' => 'EQ:Acme', 'traitTenant' => ['search' => ['name' => 'EQ:Main']]],
            'order_by' => ['tenant.name' => 'asc'],
        ]);

        $this->assertSame(['company', 'tenant', 'traitTenant', 'parentTenant', 'overriddenInBody'], array_keys($query->getEagerLoads()));
        $this->assertCount(0, $query->get());
    }

    #[Test]
    public function passes_the_declared_method_name_to_eloquent()
    {
        $query = DeviceModel::requestQuery(['relations' => ['COMPANY', 'TraitTenant']]);

        $this->assertSame(['company', 'traitTenant'], array_keys($query->getEagerLoads()));
    }

    #[Test]
    #[DataProvider('schemaRelationNames')]
    public function schema_rejects_the_name_without_running_the_method(string $method)
    {
        try {
            QueryBuilderSchema::forModel(new DeviceModel(), [$method]);
            $this->fail('The relation should be rejected.');
        } catch (InvalidRelationException) {
            // expected
        }

        $this->assertFalse(Model::isUnguarded());
        $this->assertSame([], $this->modelEvents);
        $this->assertSame([], DeviceModel::$calls);
        $this->assertSame(1, DB::table('devices')->count());
    }

    public static function schemaRelationNames(): array
    {
        return array_combine(
            static::methodsThatAreNotRelations(),
            array_map(fn (string $method) => [$method], static::methodsThatAreNotRelations())
        );
    }

    #[Test]
    public function schema_route_rejects_requested_names_without_running_the_method()
    {
        config(['api-query-builder.resource_models' => ['devices' => DeviceModel::class]]);

        $this->withoutExceptionHandling();

        try {
            $this->getJson('/api-query-builder/devices/schema?relations[]=restore');
            $this->fail('The relation should be rejected.');
        } catch (InvalidRelationException) {
            // expected
        }

        $this->assertSame([], $this->modelEvents);
        $this->assertSame([], DeviceModel::$calls);
        $this->assertNull(DB::table('devices')->value('deleted_at'));
    }

    #[Test]
    public function schema_route_discovers_only_relations_and_runs_nothing_else()
    {
        config(['api-query-builder.resource_models' => ['devices' => DeviceModel::class]]);

        $response = $this->getJson('/api-query-builder/devices/schema');

        $response->assertOk();
        $this->assertSame(
            ['company', 'company_or_tenant', 'nullable_tenant', 'overridden_in_body', 'tenant', 'trait_tenant'],
            array_keys($response->json('relations'))
        );
        $this->assertSame([], $this->modelEvents);
        $this->assertSame([], DeviceModel::$calls);
        $this->assertNull(DB::table('devices')->value('deleted_at'));
    }
}
