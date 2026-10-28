<?php

declare(strict_types = 1);

namespace PowerVending\LaravelApiQueryBuilder\Tests\Unit;

use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PowerVending\LaravelApiQueryBuilder\Exceptions\ApiQueryBuilderException;
use PowerVending\LaravelApiQueryBuilder\Schema\QueryBuilderSchema;
use PowerVending\LaravelApiQueryBuilder\Tests\DatabaseTestCase;
use PowerVending\LaravelApiQueryBuilder\Tests\Fixtures\{CompanyFixtureModel, ConfigurationModel, TerminalModel};

class ForbiddenColumnsTest extends DatabaseTestCase
{
    /**
     * Every key MariaDB resolves to the 'serial' column of terminals.
     */
    public static function keysReadingAForbiddenColumn(): array
    {
        return [
            'same case' => ['serial'],
            'upper case' => ['SERIAL'],
            'mixed case' => ['sErIaL'],
            'dotless i' => ['serıal'],
            'JSON path' => ['serial->key'],
            'JSON path, upper case' => ['SERIAL->key'],
        ];
    }

    #[Test]
    #[DataProvider('keysReadingAForbiddenColumn')]
    public function rejects_a_column_forbidden_by_the_model_in_any_spelling_the_database_resolves(string $key)
    {
        config(['api-query-builder.model_options' => [
            TerminalModel::class => ['forbidden_columns' => ['serial']],
        ]]);

        $this->expectException(ApiQueryBuilderException::class);
        $this->expectExceptionMessage('field is forbidden');

        TerminalModel::requestQuery(['search' => [$key => 'EQ:abc']]);
    }

    #[Test]
    #[DataProvider('keysReadingAForbiddenColumn')]
    public function rejects_a_globally_forbidden_column_in_any_spelling_the_database_resolves(string $key)
    {
        config(['api-query-builder.global_forbidden_columns' => ['serial']]);

        $this->expectException(ApiQueryBuilderException::class);
        $this->expectExceptionMessage('field is forbidden');

        TerminalModel::requestQuery(['search' => [$key => 'EQ:abc']]);
    }

    #[Test]
    public function rejects_a_forbidden_column_written_in_upper_case_in_the_config()
    {
        config(['api-query-builder.global_forbidden_columns' => ['SERIAL']]);

        $this->expectException(ApiQueryBuilderException::class);
        $this->expectExceptionMessage("Searching by 'serial' field is forbidden.");

        TerminalModel::requestQuery(['search' => ['serial' => 'EQ:abc']]);
    }

    #[Test]
    public function rejects_a_forbidden_primary_key()
    {
        config(['api-query-builder.global_forbidden_columns' => ['id']]);

        $this->expectException(ApiQueryBuilderException::class);
        $this->expectExceptionMessage("Searching by 'id' field is forbidden.");

        TerminalModel::requestQuery(['search' => ['id' => 'EQ:1']]);
    }

    public static function keysReadingAForbiddenColumnOfARelatedModel(): array
    {
        return [
            'dot notation' => [['company.name' => 'EQ:abc']],
            'dot notation, upper case' => [['company.NAME' => 'EQ:abc']],
            'dot notation, negated' => [['company.!name' => 'EQ:abc']],
            'dot notation, JSON path' => [['company.name->key' => 'EQ:abc']],
            'sub-search' => [['company' => ['search' => ['NAME' => 'EQ:abc']]]],
        ];
    }

    #[Test]
    #[DataProvider('keysReadingAForbiddenColumnOfARelatedModel')]
    public function rejects_a_column_forbidden_by_the_related_model(array $search)
    {
        config(['api-query-builder.model_options' => [
            CompanyFixtureModel::class => ['forbidden_columns' => ['name']],
        ]]);

        $this->expectException(ApiQueryBuilderException::class);
        $this->expectExceptionMessage('field is forbidden');

        TerminalModel::requestQuery(['search' => $search]);
    }

    #[Test]
    public function rejects_a_column_forbidden_by_a_model_two_relations_away()
    {
        config(['api-query-builder.model_options' => [
            ConfigurationModel::class => ['forbidden_columns' => ['name']],
        ]]);

        $this->expectException(ApiQueryBuilderException::class);
        $this->expectExceptionMessage("Searching by 'company.configurations.Name' field is forbidden.");

        TerminalModel::requestQuery(['search' => ['company.configurations.Name' => 'EQ:abc']]);
    }

    #[Test]
    public function rejects_a_dotted_key_forbidden_by_the_model_itself()
    {
        config(['api-query-builder.model_options' => [
            TerminalModel::class => ['forbidden_columns' => ['company.name']],
        ]]);

        $this->expectException(ApiQueryBuilderException::class);
        $this->expectExceptionMessage("Searching by 'COMPANY.NAME' field is forbidden.");

        TerminalModel::requestQuery(['search' => ['COMPANY.NAME' => 'EQ:abc']]);
    }

    #[Test]
    public function still_searches_the_columns_that_are_not_forbidden()
    {
        config([
            'api-query-builder.global_forbidden_columns' => ['secret'],
            'api-query-builder.model_options' => [
                TerminalModel::class => ['forbidden_columns' => ['serial']],
                CompanyFixtureModel::class => ['forbidden_columns' => ['id']],
            ],
        ]);

        $query = TerminalModel::requestQuery(['search' => ['name' => 'EQ:abc', 'company.name' => 'EQ:Acme']]);

        $this->assertCount(0, $query->get());
    }

    #[Test]
    public function rejects_a_forbidden_custom_field_column_in_another_case()
    {
        config(['api-query-builder.global_forbidden_columns' => ['serial']]);

        $this->expectException(ApiQueryBuilderException::class);
        $this->expectExceptionMessage('field is forbidden');

        TerminalModel::requestQuery(['search' => ['&&_INC_CF' => ['custom_field_id' => '5', 'SERIAL' => 'EQ:abc']]]);
    }

    #[Test]
    public function keeps_the_global_forbidden_columns_when_eloquent_exclusion_reads_the_fillable_columns()
    {
        config([
            'api-query-builder.global_forbidden_columns' => ['serial'],
            'api-query-builder.model_options' => [
                FillableTerminalModel::class => ['eloquent_exclusion' => true],
            ],
        ]);

        $this->expectException(ApiQueryBuilderException::class);
        $this->expectExceptionMessage("Searching by 'serial' field is forbidden.");

        FillableTerminalModel::requestQuery(['search' => ['serial' => 'EQ:abc']]);
    }

    #[Test]
    public function schema_leaves_out_forbidden_columns_written_in_another_case()
    {
        config(['api-query-builder.global_forbidden_columns' => ['SERIAL']]);

        $schema = QueryBuilderSchema::forModel(new TerminalModel(), []);

        $this->assertArrayNotHasKey('serial', $schema['searchable_columns']);
        $this->assertNotContains('serial', $schema['sortable_columns']);
        $this->assertArrayHasKey('name', $schema['searchable_columns']);
    }
}

class FillableTerminalModel extends TerminalModel
{
    protected $guarded = ['*'];

    protected $fillable = ['name', 'serial', 'company_id'];
}
