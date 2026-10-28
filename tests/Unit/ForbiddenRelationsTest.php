<?php

declare(strict_types = 1);

namespace PowerVending\LaravelApiQueryBuilder\Tests\Unit;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PowerVending\LaravelApiQueryBuilder\ApiQuery;
use PowerVending\LaravelApiQueryBuilder\Exceptions\InvalidRelationException;
use PowerVending\LaravelApiQueryBuilder\Schema\QueryBuilderSchema;
use PowerVending\LaravelApiQueryBuilder\Tests\Fixtures\{TerminalModel, TicketModel};
use PowerVending\LaravelApiQueryBuilder\Tests\{CompanyModel, DatabaseTestCase, TestModel};

class ForbiddenRelationsTest extends DatabaseTestCase
{
    protected function search(Builder $builder, array $input): Builder
    {
        (new ApiQuery($builder, $input))->search();

        return $builder;
    }

    /**
     * PHP resolves every one of these to comments(), so each must be as forbidden as 'comments'.
     */
    public static function spellingsOfAForbiddenRelation(): array
    {
        return [
            'upper case' => ['COMMENTS'],
            'inverted case' => ['cOMMENTS'],
            'last letter upper' => ['commentS'],
            'first letter upper' => ['Comments'],
            'hyphen inside' => ['com-ments'],
            'underscore inside' => ['comment_s'],
            'snake upper case' => ['COMMENT_S'],
        ];
    }

    public static function entryPoints(): array
    {
        return [
            'relations' => [fn (string $name) => ['relations' => [$name]]],
            'relations with constraints' => [fn (string $name) => ['relations' => [[$name => ['search' => ['id' => 'EQ:1']]]]]],
            'doesnt_have_relations' => [fn (string $name) => ['doesnt_have_relations' => [$name]]],
            'search sub-search' => [fn (string $name) => ['search' => [$name => ['search' => ['id' => 'EQ:1']]]]],
            'search dot notation' => [fn (string $name) => ['search' => ["$name.body" => 'EQ:x']]],
        ];
    }

    public static function forbiddenSpellingsPerEntryPoint(): iterable
    {
        foreach (static::entryPoints() as $entryPoint => [$input]) {
            foreach (static::spellingsOfAForbiddenRelation() as $spelling => [$name]) {
                yield "$entryPoint, $spelling" => [$input($name)];
            }
        }
    }

    #[Test]
    #[DataProvider('forbiddenSpellingsPerEntryPoint')]
    public function rejects_a_forbidden_relation_in_any_spelling_php_resolves_to_it(array $input)
    {
        config(['api-query-builder.model_options' => [
            TicketModel::class => ['forbidden_relations' => ['comments']],
        ]]);

        $this->expectException(InvalidRelationException::class);

        $this->search((new TicketModel())->newQuery(), $input);
    }

    #[Test]
    #[DataProvider('spellingsOfAForbiddenRelation')]
    public function rejects_any_spelling_of_a_globally_forbidden_relation(string $name)
    {
        config(['api-query-builder.global_forbidden_relations' => ['comments']]);

        $this->expectException(InvalidRelationException::class);

        $this->search((new TicketModel())->newQuery(), ['relations' => [$name]]);
    }

    #[Test]
    public function rejects_a_forbidden_relation_written_in_snake_case_in_the_config()
    {
        config(['api-query-builder.model_options' => [
            TicketModel::class => ['forbidden_relations' => ['updated_by']],
        ]]);

        $this->expectException(InvalidRelationException::class);

        $this->search((new TicketModel())->newQuery(), ['relations' => ['UPDATEDBY']]);
    }

    #[Test]
    #[DataProvider('spellingsOfAForbiddenRelation')]
    public function schema_rejects_any_spelling_of_a_forbidden_relation(string $name)
    {
        config(['api-query-builder.model_options' => [
            TicketModel::class => ['forbidden_relations' => ['comments']],
        ]]);

        $this->expectException(InvalidRelationException::class);

        QueryBuilderSchema::forModel(new TicketModel(), [$name]);
    }

    public static function requestsReachingAForbiddenDottedPath(): array
    {
        return [
            'relations' => [['relations' => ['company.users']]],
            'relations, other case' => [['relations' => ['COMPANY.USERS']]],
            'relations, deeper' => [['relations' => ['company.users.profile']]],
            'doesnt_have_relations' => [['doesnt_have_relations' => ['company.users']]],
            'search dot notation' => [['search' => ['company.users.name' => 'EQ:x']]],
            'search sub-search' => [['search' => ['company.users' => ['search' => ['name' => 'EQ:x']]]]],
            'search sub-search split in two' => [['search' => ['company' => ['search' => ['users' => ['search' => ['name' => 'EQ:x']]]]]]],
            'search dot notation inside a sub-search' => [['search' => ['company' => ['search' => ['users.name' => 'EQ:x']]]]],
        ];
    }

    #[Test]
    #[DataProvider('requestsReachingAForbiddenDottedPath')]
    public function rejects_a_globally_forbidden_dotted_path_however_it_is_reached(array $input)
    {
        config(['api-query-builder.global_forbidden_relations' => ['company.users']]);

        $this->expectException(InvalidRelationException::class);

        $this->search((new TestModel())->newQuery(), $input);
    }

    #[Test]
    #[DataProvider('requestsReachingAForbiddenDottedPath')]
    public function rejects_a_dotted_path_forbidden_by_the_model_however_it_is_reached(array $input)
    {
        config(['api-query-builder.model_options' => [
            TestModel::class => ['forbidden_relations' => ['company.users']],
        ]]);

        $this->expectException(InvalidRelationException::class);

        $this->search((new TestModel())->newQuery(), $input);
    }

    #[Test]
    public function rejects_a_forbidden_dotted_path_split_into_a_constrained_relation()
    {
        config(['api-query-builder.global_forbidden_relations' => ['company.configurations']]);

        DB::table('companies')->insert(['id' => 1, 'name' => 'Acme']);
        DB::table('terminals')->insert(['name' => 'T1', 'company_id' => 1]);

        $this->expectException(InvalidRelationException::class);
        $this->expectExceptionMessage("Relation 'configurations' does not exist");

        // The constraint runs when the relation is loaded, so the query must find a row to load it for.
        TerminalModel::requestQuery(['relations' => [['company' => ['relations' => ['configurations']]]]])->get();
    }

    #[Test]
    public function a_dotted_path_leaves_the_rest_of_the_relations_reachable()
    {
        config(['api-query-builder.global_forbidden_relations' => ['company.users']]);

        $builder = $this->search((new TestModel())->newQuery(), [
            'relations' => ['company', 'company.address', 'related.nested'],
            'search' => ['company' => ['search' => ['address.street' => 'EQ:x']]],
        ]);

        $this->assertSame(['company', 'company.address', 'related', 'related.nested'], array_keys($builder->getEagerLoads()));
    }

    #[Test]
    public function a_dotted_path_does_not_forbid_its_last_relation_reached_from_another_model()
    {
        config(['api-query-builder.global_forbidden_relations' => ['company.users']]);

        $builder = $this->search((new CompanyModel())->newQuery(), ['relations' => ['users']]);

        $this->assertSame(['users'], array_keys($builder->getEagerLoads()));
    }

    #[Test]
    public function schema_rejects_a_forbidden_dotted_path()
    {
        config(['api-query-builder.global_forbidden_relations' => ['company.users']]);

        $this->expectException(InvalidRelationException::class);
        $this->expectExceptionMessage("Relation 'users' does not exist on model '" . CompanyModel::class . "'.");

        QueryBuilderSchema::forModel(new TestModel(), ['company.users']);
    }
}
