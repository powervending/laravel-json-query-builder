<?php

declare(strict_types = 1);

namespace PowerVending\LaravelApiQueryBuilder\Tests\Fixtures\Concerns;

use PowerVending\LaravelApiQueryBuilder\Tests\Fixtures\CompanyFixtureModel;

/**
 * Used through HasTraitRelations, to cover a trait brought by another trait.
 */
trait HasNestedTraitMethods
{
    public function nestedTraitCompany()
    {
        static::recordCall(__FUNCTION__);

        return $this->belongsTo(CompanyFixtureModel::class, 'company_id', 'id');
    }
}
