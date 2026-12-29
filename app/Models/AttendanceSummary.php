<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\TenantTrait;

class AttendanceSummary extends Model
{
    use TenantTrait;
    use \App\Traits\LimitedToHrCompanies;
    protected $guarded = [];
}
