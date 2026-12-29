<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use App\Traits\TenantTrait;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

/**
 * Columns used across the app, declared for static analysis (Larastan).
 *
 * @property int $id
 * @property int|null $tenant_id
 * @property string $name
 * @property string|null $email
 * @property string|null $employee_id
 * @property string $role
 * @property-read mixed $pivot user_reporting_heads row (is_primary), set on users loaded through reportingHeads() / directReports()
 */
class User extends Authenticatable implements JWTSubject
{
    use \App\Traits\Auditable; // audit log: field-level change history (docs/architecture.md)

    protected string $auditModule = 'employee';

    protected array $auditExclude = ['last_login_at', 'last_login_token', 'fcm_tokens', 'remember_token'];

    /** @use HasFactory<\Database\Factories\UserFactory> */
    use TenantTrait, HasFactory, Notifiable;

    /**
     * Get the identifier that will be stored in the subject claim of the JWT.
     */
    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    /**
     * Return a key value array, containing any custom claims to be added to the JWT.
     *
     * @return array<string, mixed>
     */
    public function getJWTCustomClaims()
    {
        return [];
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'employee_id',
        'card_number',
        'password',
        'role',
        'contact',
        'status',
        'company_id',
        'must_change_password',
         'fcm_tokens' => 'array', // If multi-company SaaS

    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
              'fcm_tokens' => 'array',
            'must_change_password' => 'boolean',
        ];
    }
    /**
     * Get the basic details for the user.
     */
    public function basicDetails()
    {
        return $this->hasOne(UserBasicDetail::class);
    }

    /** Up to two initials for an avatar; extra spaces in the name are fine ("SUMIT " → S). */
    public static function initials(?string $name): string
    {
        $words = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];

        return implode('', array_map(fn (string $word) => mb_strtoupper(mb_substr($word, 0, 1)), array_slice($words, 0, 2)));
    }

    /**
     * Get the job details for the user.
     */
    public function jobDetails()
    {
        return $this->hasOne(UserJobDetail::class);
    }
    public function payrolls()
    {
        return $this->hasOne(UserPayroll::class);
    }

    /**
     * Get the bank details for the user.
     */
    public function bankDetails()
    {
        return $this->hasOne(UserBankDetail::class);
    }

    /**
     * Get the location details for the user.
     */
    public function location()
    {
        return $this->hasOne(UserLocation::class);
    }
    public function shifts()
    {
        return $this->hasMany(UserShift::class, 'user_id');
    }

    /**
     * Get the week offs for this user
     */
    public function weekoffs()
    {
        return $this->hasMany(UserWeekoffs::class, 'user_id');
    }
    public function scopeFindByEmployeeId($query, $employeeId)
    {
        return $query->where('employee_id', $employeeId)
            ->where('tenant_id', session('tenant_id'));
    }
    public function attendances()
    {
        return $this->hasMany(Attendance::class);
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function teamMembers()
    {
        return $this->hasMany(UserJobDetail::class, 'reporting_head', 'user_id');
    }

    /**
     * Full set of reporting heads (multi-head support). Kept alongside
     * user_job_details.reporting_head, which remains the denormalized
     * primary head for backward compatibility. See docs/modules.md.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany<User, $this>
     */
    public function reportingHeads(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_reporting_heads', 'user_id', 'reporting_head_id')
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    /**
     * Locations the employee may clock in / out at, primary first; none = any
     * location. Save only through EmployeeAttendanceLocations::sync().
     */
    public function attendanceLocations(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(AttendanceLocation::class, 'user_attendance_locations', 'user_id', 'attendance_location_id')
            ->withPivot('is_primary')
            ->withTimestamps()
            ->orderByDesc('user_attendance_locations.is_primary')
            ->orderBy('user_attendance_locations.id');
    }

    public function directReports()
    {
        return $this->belongsToMany(User::class, 'user_reporting_heads', 'reporting_head_id', 'user_id')
            ->withTimestamps();
    }

    public function documents()
    {
        return $this->hasMany(EmployeeDocument::class, 'user_id');
    }

    public function assetAssignments()
    {
        return $this->hasMany(AssetAssignment::class, 'user_id');
    }

    /**
     * Employees the signed-in user may work with: everyone, except for an HR user limited to some group
     * companies (App\Services\Company\CompanyAccess). For pages that show or change employee data;
     * plain name lists (reporting heads, project members) stay complete.
     */
    public function scopeMine($query)
    {
        return app(\App\Services\Company\CompanyAccess::class)->limit($query, 'users.id');
    }

    /**
     * Canonical "my team" query: users who report to $headId via ANY of
     * their reporting heads, not just the primary. Replaces ad hoc
     * UserJobDetail::where('reporting_head', $headId) call sites.
     */
    public function scopeManagedBy($query, $headId)
    {
        return $query->whereHas('reportingHeads', function ($q) use ($headId) {
            $q->where('reporting_head_id', $headId);
        });
    }

    /**
     * Does $userId report to $headId directly OR through other managers
     * (Pragya → Sakshi → head)? Walks up user_reporting_heads level by level;
     * every reporting head counts, loops are ignored, at most $maxDepth levels.
     */
    public static function reportsUpTo(int $userId, int $headId, int $maxDepth = 10): bool
    {
        $level = [$userId];
        $seen = [$userId => true];
        for ($depth = 0; $level !== [] && $depth < $maxDepth; $depth++) {
            $heads = \Illuminate\Support\Facades\DB::table('user_reporting_heads')
                ->whereIn('user_id', $level)->pluck('reporting_head_id')->map(fn ($h) => (int) $h)->unique()->all();
            if (in_array($headId, $heads, true)) {
                return true;
            }
            $level = array_values(array_filter($heads, fn ($h) => ! isset($seen[$h])));
            foreach ($level as $h) {
                $seen[$h] = true;
            }
        }

        return false;
    }
    public function UserPayrolls()
    {
        return $this->hasMany(UserPayroll::class, 'user_id');
    }

    public function currentPayroll()
    {
        return $this->hasOne(UserPayroll::class, 'user_id')->where('is_current', true);
    }

    /** Payroll rebuild — Phase 8: the dynamic-engine equivalent of currentPayroll(). */
    public function dynamicPayrollStructures()
    {
        return $this->hasMany(\App\Models\PayrollEmployeeStructure::class, 'user_id');
    }

    public function currentDynamicPayrollStructure()
    {
        return $this->hasOne(\App\Models\PayrollEmployeeStructure::class, 'user_id')->where('is_current', true);
    }

    public function monthlyPayrolls()
    {
        return $this->hasMany(MonthlyPayroll::class, 'user_id');
    }

    // Add these relationships to your User model

    public function loans()
    {
        return $this->hasMany(Loan::class);
    }

    public function activeLoans()
    {
        return $this->hasMany(Loan::class)->where('status', 'active');
    }

    public function loanRepayments()
    {
        return $this->hasManyThrough(LoanRepayment::class, Loan::class);
    }

    public function getTotalLoanAmountAttribute()
    {
        return $this->loans()->sum('amount');
    }

    public function getRemainingLoanAmountAttribute()
    {
        return $this->loans()->sum('remaining_amount');
    }

    public function getMonthlyLoanDeductionAttribute()
    {
        return $this->activeLoans()
            ->join('loan_repayments', 'loans.id', '=', 'loan_repayments.loan_id')
            ->where('loan_repayments.status', 'pending')
            ->where('loan_repayments.month', date('Y-m'))
            ->sum('loan_repayments.emi_amount');
    }
    public function leaves()
    {
        return $this->hasMany(Leave::class);
    }

    public function getActiveFcmTokens()
    {
        return collect($this->fcm_tokens ?? [])->pluck('token')->toArray();
    }


    public function regularizationRequests()
    {
        return $this->hasMany(AttendanceRegularization::class);
    }
    
     public function leaveBalance()
    {
        return $this->hasMany(LeaveBalance::class);  // ✅ Correct for one-to-one relationship
    }

    /**
     * Get all leave transactions for the user
     * One user can have many transaction records
     */
    public function leaveTransactions()
    {
        return $this->hasMany(LeaveTransaction::class);
    }

    // Helper method to get joining date from job details
    public function getJoiningDateAttribute()
    {
        return $this->jobDetails?->joining_date;
    }

    // Helper method to get current leave balance
    public function getCurrentLeaveBalanceAttribute()
    {
        return $this->leaveBalance?->balance ?? 0;
    }
      public function offboardingRequests()
    {
        return $this->hasMany(OffboardingRequest::class, 'employee_id');
    }

    public function activeOffboardingRequest()
    {
        return $this->hasOne(OffboardingRequest::class, 'employee_id')
            ->whereIn('status', ['pending_approval', 'approved']);
    }

    public function completedOffboardingRequest()
    {
        return $this->hasOne(OffboardingRequest::class, 'employee_id')
            ->where('status', 'completed');
    }

    public function exitInterviews()
    {
        return $this->hasMany(ExitInterview::class, 'employee_id');
    }

    public function conductedExitInterviews()
    {
        return $this->hasMany(ExitInterview::class, 'interviewer_id');
    }

    public function approvedOffboardings()
    {
        return $this->hasMany(OffboardingRequest::class, 'approved_by');
    }

    public function createdOffboardings()
    {
        return $this->hasMany(OffboardingRequest::class, 'created_by');
    }

    // Accessor to check if employee is offboarded
    public function getIsOffboardedAttribute()
    {
        return $this->offboardingRequests()
            ->where('status', 'completed')
            ->exists();
    }

    // Accessor to get active offboarding
    public function getActiveOffboardingAttribute()
    {
        return $this->offboardingRequests()
            ->whereIn('status', ['pending_approval', 'approved'])
            ->first();
    }
}
