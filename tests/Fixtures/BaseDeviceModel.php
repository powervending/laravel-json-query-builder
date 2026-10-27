<?php

declare(strict_types = 1);

namespace PowerVending\LaravelApiQueryBuilder\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use PowerVending\LaravelApiQueryBuilder\Tests\Fixtures\Concerns\RecordsCalls;

/**
 * Parent class of DeviceModel, to cover methods a model inherits.
 */
abstract class BaseDeviceModel extends Model
{
    use RecordsCalls;

    public function parentTenant(): BelongsTo
    {
        return $this->belongsTo(TenantModel::class, 'tenant_id', 'id');
    }

    /**
     * A relation, but untyped and inherited, so it is never called.
     */
    public function parentCompany()
    {
        static::recordCall(__FUNCTION__);

        return $this->belongsTo(CompanyFixtureModel::class, 'company_id', 'id');
    }

    public function parentSideEffect()
    {
        static::recordCall(__FUNCTION__);
    }
}
