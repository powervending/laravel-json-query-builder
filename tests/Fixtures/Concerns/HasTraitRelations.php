<?php

declare(strict_types = 1);

namespace PowerVending\LaravelApiQueryBuilder\Tests\Fixtures\Concerns;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use PowerVending\LaravelApiQueryBuilder\Tests\Fixtures\{CompanyFixtureModel, TenantModel};

trait HasTraitRelations
{
    use HasNestedTraitMethods;

    public function traitTenant(): BelongsTo
    {
        return $this->belongsTo(TenantModel::class, 'tenant_id', 'id');
    }

    /**
     * A relation, but untyped and brought by a trait, so it is never called.
     */
    public function traitCompany()
    {
        static::recordCall(__FUNCTION__);

        return $this->belongsTo(CompanyFixtureModel::class, 'company_id', 'id');
    }

    public function traitSideEffect()
    {
        static::recordCall(__FUNCTION__);
    }

    public function overriddenInBody()
    {
        static::recordCall(__FUNCTION__);
    }
}
