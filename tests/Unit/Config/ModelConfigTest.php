<?php

declare(strict_types = 1);

namespace PowerVending\LaravelApiQueryBuilder\Tests\Unit\Config;

use App\Casts\{DynamicConfiguration, DynamicProperty};
use Illuminate\Database\Eloquent\Model;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use PowerVending\LaravelApiQueryBuilder\Config\ModelConfig;
use PowerVending\LaravelApiQueryBuilder\Tests\TestCase;

class ModelConfigTest extends TestCase
{
    protected Model $model;

    public function setUp(): void
    {
        parent::setUp();

        $this->model = Mockery::mock(Model::class);
    }

    #[Test]
    public function model_has_config()
    {
        config(['api-query-builder.model_options' => [
            get_class($this->model) => ['random_config' => '123'],
        ]]);

        $modelConfig = new ModelConfig($this->model);

        $this->assertTrue($modelConfig->hasConfig());
    }

    #[Test]
    public function has_returns_config_set()
    {
        config(['api-query-builder.model_options' => [
            get_class($this->model) => ['returns' => '123'],
        ]]);

        $modelConfig = new ModelConfig($this->model);

        $this->assertEquals(['123'], $modelConfig->getReturns());
    }

    #[Test]
    public function has_default_returns_config_set()
    {
        $modelConfig = new ModelConfig($this->model);

        $this->assertEquals(['*'], $modelConfig->getReturns());
    }

    #[Test]
    public function has_order_by_config_set()
    {
        config(['api-query-builder.model_options' => [
            get_class($this->model) => [
                'order_by' => [
                    'attribute' => 'asc',
                ],
            ],
        ]]);

        $modelConfig = new ModelConfig($this->model);

        $this->assertEquals(['attribute=asc'], $modelConfig->getOrderBy());
    }

    #[Test]
    public function has_default_order_by_config_set()
    {
        $modelConfig = new ModelConfig($this->model);

        $this->assertEquals([], $modelConfig->getOrderBy());
    }

    #[Test]
    public function resolves_dynamic_configuration_cast_to_custom_type()
    {
        $this->model->shouldReceive('getCasts')->andReturn([
            'value' => DynamicConfiguration::class,
        ]);

        $modelConfig = new ModelConfig($this->model);

        $this->assertEquals(DynamicConfiguration::class, $modelConfig->getTypeFromCast('value'));
    }

    #[Test]
    public function resolves_dynamic_property_cast_to_custom_type()
    {
        $this->model->shouldReceive('getCasts')->andReturn([
            'value' => DynamicProperty::class,
        ]);

        $modelConfig = new ModelConfig($this->model);

        $this->assertEquals(DynamicProperty::class, $modelConfig->getTypeFromCast('value'));
    }

    #[Test]
    public function compares_forbidden_relations_ignoring_case()
    {
        config(['api-query-builder.model_options' => [
            get_class($this->model) => ['forbidden_relations' => ['terminals', 'audits']],
        ]]);

        $modelConfig = new ModelConfig($this->model);

        foreach (['TERMINALS', 'tERMINALS', 'terminalS', 'term-inals', 'aUDITS', 'audit_s'] as $relation) {
            $this->assertTrue($modelConfig->isRelationForbidden($relation), "'$relation' should be forbidden.");
        }

        $this->assertFalse($modelConfig->isRelationForbidden('companies'));
    }

    #[Test]
    public function forbids_the_last_relation_of_a_dotted_entry_only_through_the_ones_before_it()
    {
        $modelConfig = new ModelConfig($this->model);
        $global = ['company.users'];

        $this->assertTrue($modelConfig->isRelationForbidden('company.users', $global));
        $this->assertTrue($modelConfig->isRelationForbidden('Company.USERS', $global));
        $this->assertTrue($modelConfig->isRelationForbidden('company.users.profile', $global));
        $this->assertTrue($modelConfig->isRelationForbidden('terminal.company.users', $global));
        $this->assertFalse($modelConfig->isRelationForbidden('company', $global));
        $this->assertFalse($modelConfig->isRelationForbidden('company.address', $global));
        $this->assertFalse($modelConfig->isRelationForbidden('users', $global));
    }

    #[Test]
    public function forbids_everything_below_a_forbidden_relation()
    {
        $modelConfig = new ModelConfig($this->model);

        $this->assertTrue($modelConfig->isRelationForbidden('company.users', ['company']));
        $this->assertTrue($modelConfig->isRelationForbidden('COMPANY.address', ['company']));
    }
}
