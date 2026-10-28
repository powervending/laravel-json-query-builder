<?php

declare(strict_types = 1);

namespace PowerVending\LaravelApiQueryBuilder\Tests\Unit\RequestParameters;

use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PowerVending\LaravelApiQueryBuilder\Exceptions\ApiQueryBuilderException;
use PowerVending\LaravelApiQueryBuilder\Tests\DatabaseTestCase;
use PowerVending\LaravelApiQueryBuilder\Tests\Fixtures\{CompanyFixtureModel, TerminalModel};

/**
 * order_by goes through the same forbidden columns and relations as search.
 */
class OrderByForbiddenTest extends DatabaseTestCase
{
    public static function orderingsByAForbiddenColumn(): array
    {
        return [
            'column' => [['serial' => 'asc']],
            'column without direction' => [['serial']],
            'upper case' => [['SERIAL' => 'desc']],
            'JSON path' => [['serial->key' => 'asc']],
            'prefixed with the table' => [['terminals.serial' => 'asc']],
            'prefixed with the table, upper case' => [['TERMINALS.SERIAL' => 'asc']],
        ];
    }

    #[Test]
    #[DataProvider('orderingsByAForbiddenColumn')]
    public function rejects_a_column_forbidden_by_the_model(array $orderBy)
    {
        config(['api-query-builder.model_options' => [
            TerminalModel::class => ['forbidden_columns' => ['serial']],
        ]]);

        $this->expectException(ApiQueryBuilderException::class);
        $this->expectExceptionMessage('field is forbidden');

        TerminalModel::requestQuery(['order_by' => $orderBy]);
    }

    #[Test]
    #[DataProvider('orderingsByAForbiddenColumn')]
    public function rejects_a_globally_forbidden_column(array $orderBy)
    {
        config(['api-query-builder.global_forbidden_columns' => ['serial']]);

        $this->expectException(ApiQueryBuilderException::class);
        $this->expectExceptionMessage('field is forbidden');

        TerminalModel::requestQuery(['order_by' => $orderBy]);
    }

    public static function orderingsByAForbiddenColumnOfARelatedModel(): array
    {
        return [
            'relation column' => [['company.name' => 'asc']],
            'relation column, upper case' => [['company.NAME' => 'asc']],
            'relation column, JSON path' => [['company.name->key' => 'asc']],
            'alias joined by an earlier entry' => [['company.id' => 'asc', 'companies.name' => 'asc']],
        ];
    }

    #[Test]
    #[DataProvider('orderingsByAForbiddenColumnOfARelatedModel')]
    public function rejects_a_column_forbidden_by_the_related_model(array $orderBy)
    {
        config(['api-query-builder.model_options' => [
            CompanyFixtureModel::class => ['forbidden_columns' => ['name']],
        ]]);

        $this->expectException(ApiQueryBuilderException::class);
        $this->expectExceptionMessage('field is forbidden');

        TerminalModel::requestQuery(['order_by' => $orderBy]);
    }

    #[Test]
    public function rejects_a_dotted_key_forbidden_by_the_model_itself()
    {
        config(['api-query-builder.model_options' => [
            TerminalModel::class => ['forbidden_columns' => ['company.name']],
        ]]);

        $this->expectException(ApiQueryBuilderException::class);
        $this->expectExceptionMessage("Ordering by 'Company.Name' field is forbidden.");

        TerminalModel::requestQuery(['order_by' => ['Company.Name' => 'asc']]);
    }

    #[Test]
    public function checks_the_column_before_joining_the_relation()
    {
        config(['api-query-builder.model_options' => [
            CompanyFixtureModel::class => ['forbidden_columns' => ['name']],
        ]]);

        $query = TerminalModel::query();

        try {
            $query->requestQuery(['order_by' => ['company.name' => 'asc']]);
            $this->fail('The ordering should be rejected.');
        } catch (ApiQueryBuilderException) {
            // expected
        }

        $this->assertNull($query->getQuery()->joins);
    }

    public static function orderingsThroughAForbiddenRelation(): array
    {
        return [
            'relation' => [['company.name' => 'asc']],
            'relation, upper case' => [['COMPANY.name' => 'asc']],
            'relation, inverted case' => [['cOMPANY.name' => 'asc']],
            'relation, hyphen inside' => [['com-pany.name' => 'asc']],
            'deeper path' => [['company.configurations.name' => 'asc']],
        ];
    }

    #[Test]
    #[DataProvider('orderingsThroughAForbiddenRelation')]
    public function rejects_a_relation_forbidden_by_the_model(array $orderBy)
    {
        config(['api-query-builder.model_options' => [
            TerminalModel::class => ['forbidden_relations' => ['company']],
        ]]);

        $this->expectException(ApiQueryBuilderException::class);
        $this->expectExceptionMessageMatches("/^Relation '[^']+' does not exist while ordering by/");

        TerminalModel::requestQuery(['order_by' => $orderBy]);
    }

    #[Test]
    public function rejects_a_forbidden_dotted_relation_path()
    {
        config(['api-query-builder.global_forbidden_relations' => ['company.configurations']]);

        $this->expectException(ApiQueryBuilderException::class);
        $this->expectExceptionMessage("Relation 'configurations' does not exist while ordering by 'company.configurations.name'.");

        TerminalModel::requestQuery(['order_by' => ['company.configurations.name' => 'asc']]);
    }

    #[Test]
    public function rejects_a_forbidden_dotted_relation_path_split_into_a_sub_search()
    {
        config(['api-query-builder.global_forbidden_relations' => ['company.configurations']]);

        $this->expectException(ApiQueryBuilderException::class);
        $this->expectExceptionMessage("Relation 'configurations' does not exist while ordering by 'configurations.name'.");

        TerminalModel::requestQuery(['search' => ['company' => ['order_by' => ['configurations.name' => 'asc']]]]);
    }

    #[Test]
    public function rejects_a_globally_forbidden_column_of_a_table_the_application_joined()
    {
        config(['api-query-builder.global_forbidden_columns' => ['name']]);

        $this->expectException(ApiQueryBuilderException::class);
        $this->expectExceptionMessage("Ordering by 'tenants.name' field is forbidden.");

        TerminalModel::query()
            ->leftJoin('tenants', 'tenants.id', '=', 'terminals.tenant_id')
            ->requestQuery(['order_by' => ['tenants.name' => 'asc']]);
    }

    #[Test]
    public function still_orders_by_the_columns_and_relations_that_are_not_forbidden()
    {
        config([
            'api-query-builder.global_forbidden_columns' => ['secret'],
            'api-query-builder.global_forbidden_relations' => ['company.configurations'],
            'api-query-builder.model_options' => [
                TerminalModel::class => ['forbidden_columns' => ['serial'], 'forbidden_relations' => ['tenant']],
            ],
        ]);

        $query = TerminalModel::requestQuery(['order_by' => ['name' => 'asc', 'company.name' => 'desc', 'companies.id' => 'asc']]);

        $this->assertStringContainsString(
            'order by "terminals"."name" asc, "companies"."name" desc, "companies"."id" asc',
            $query->toSql()
        );
        $this->assertCount(0, $query->get());
    }
}
