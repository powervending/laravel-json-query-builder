<?php

declare(strict_types = 1);

namespace PowerVending\LaravelApiQueryBuilder\Tests\Fixtures;

use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany, HasOne};
use Illuminate\Database\Eloquent\SoftDeletes;
use PowerVending\LaravelApiQueryBuilder\Tests\Fixtures\Concerns\HasTraitRelations;
use PowerVending\LaravelApiQueryBuilder\Traits\ApiQueryBuilder;

/**
 * Model whose methods cover every case of the relation rule: relations the package may call
 * (typed anywhere, untyped in the class body) and methods it must never call.
 */
class DeviceModel extends BaseDeviceModel
{
    use ApiQueryBuilder;
    use HasTraitRelations {
        traitSideEffect as aliasedSideEffect;
    }
    use SoftDeletes;

    protected $table = 'devices';

    protected $guarded = [];

    public function company()
    {
        return $this->belongsTo(CompanyFixtureModel::class, 'company_id', 'id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(TenantModel::class, 'tenant_id', 'id');
    }

    public function nullableTenant(): ?BelongsTo
    {
        return $this->belongsTo(TenantModel::class, 'tenant_id', 'id');
    }

    public function companyOrTenant(): BelongsTo|HasOne
    {
        return $this->belongsTo(CompanyFixtureModel::class, 'company_id', 'id');
    }

    /**
     * Overrides the trait's method, so this body method is the one PHP calls.
     */
    public function overriddenInBody()
    {
        return $this->belongsTo(TenantModel::class, 'tenant_id', 'id');
    }

    public function label()
    {
        return 'not a relation';
    }

    public function typedNonRelation(): string
    {
        static::recordCall(__FUNCTION__);

        return 'not a relation';
    }

    public function typedSelf(): self
    {
        static::recordCall(__FUNCTION__);

        return $this;
    }

    public function companiesFor($tenantId): HasMany
    {
        static::recordCall(__FUNCTION__);

        return $this->hasMany(CompanyFixtureModel::class, 'id', 'company_id')->where('tenant_id', $tenantId);
    }

    public static function staticSideEffect()
    {
        static::recordCall(__FUNCTION__);
    }

    protected function protectedCompany()
    {
        static::recordCall(__FUNCTION__);

        return $this->belongsTo(CompanyFixtureModel::class, 'company_id', 'id');
    }
}
