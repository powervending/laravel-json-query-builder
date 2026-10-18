<?php

declare(strict_types = 1);

namespace PowerVending\LaravelApiQueryBuilder\Tests\Unit\SearchCallbacks;

use Exception;
use Illuminate\Database\Eloquent\Builder;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use PowerVending\LaravelApiQueryBuilder\SearchCallbacks\NotBetween;
use PowerVending\LaravelApiQueryBuilder\SearchParser;
use PowerVending\LaravelApiQueryBuilder\Tests\TestCase;

class NotBetweenTest extends TestCase
{
    protected Builder $builder;

    protected SearchParser $searchParser;

    public function setUp(): void
    {
        parent::setUp();

        /**
         * @var Builder $builder
         */
        $this->builder = app(Builder::class);

        $this->searchParser = Mockery::mock(SearchParser::class);
        $this->searchParser->type = 'test';
        $this->searchParser->column = 'test';
        $this->searchParser->shouldReceive('isModelRelation')->andReturn(false);
    }

    #[Test]
    public function produces_query()
    {
        $this->searchParser->values = ['123', '456'];

        new NotBetween($this->builder, $this->searchParser);

        $sql = 'select * where "test" not between ? and ?';

        $this->assertEquals($sql, $this->builder->toSql());
    }

    #[Test]
    public function fails_on_one_parameter()
    {
        $this->expectException(Exception::class);

        $this->searchParser->values = ['1 parameter only'];

        new NotBetween($this->builder, $this->searchParser);
    }

    #[Test]
    public function fails_on_more_than_two_parameters()
    {
        $this->expectException(Exception::class);

        $this->searchParser->values = ['1', '2', '3'];

        new NotBetween($this->builder, $this->searchParser);
    }
}
