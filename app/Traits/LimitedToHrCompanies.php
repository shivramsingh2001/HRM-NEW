<?php

namespace App\Traits;

use App\Services\Company\CompanyAccess;
use Illuminate\Database\Eloquent\Builder;

/**
 * For employee records (leave, attendance, payslip, ...): an HR user limited to some group companies
 * only finds, and can only save, the records of the people they may work with (App\Services\Company\CompanyAccess).
 * The employee is `user_id`, or the column in $companyOwnerColumn.
 */
trait LimitedToHrCompanies
{
    protected static function bootLimitedToHrCompanies(): void
    {
        static::addGlobalScope('hr_companies', fn (Builder $query) => app(CompanyAccess::class)
            ->limit($query, $query->getModel()->qualifyColumn($query->getModel()->companyOwnerColumn())));

        static::saving(function ($model) {
            $owner = (int) $model->getAttribute($model->companyOwnerColumn());
            if ($owner > 0) {
                app(CompanyAccess::class)->guard($owner);
            }
        });
    }

    public function companyOwnerColumn(): string
    {
        return property_exists($this, 'companyOwnerColumn') ? $this->companyOwnerColumn : 'user_id';
    }
}
