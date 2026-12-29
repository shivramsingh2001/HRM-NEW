<?php

namespace Tests\Feature;

use App\Exceptions\ReportScheduleException;
use App\Models\MonthlyPayroll;
use App\Models\ReportSchedule;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserJobDetail;
use App\Services\Broadcast\BroadcastAudienceResolver;
use App\Services\Company\EmployeeCompany;
use App\Services\Company\GroupCompanies;
use App\Services\Dashboard\AdminDashboard;
use App\Services\Dashboard\AdminDashboardPayload;
use App\Services\FeatureService;
use App\Services\Reports\ReportFileGenerator;
use App\Support\ReportCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Group Companies phase 4: reports, scheduled reports, dashboard and broadcast per company. Shared dev DB, everything rolled back. */
class GroupCompanyReportsTest extends TestCase
{
    /** Reports without people of one company: projects are shared by all companies. */
    private const SHARED = ['project.'];

    /** One row = one record of one person, so the two companies together make the whole report. */
    private const ONE_ROW_PER_PERSON = [
        'attendance.punches', 'attendance.overall', 'attendance.summary', 'leave.balance', 'leave.register', 'leave.regularization',
        'payroll.monthly', 'payroll.structure', 'payroll.loan', 'expense.register', 'site-visit.monthly', 'task.employee-monthly',
    ];

    private Tenant $tenant;

    private User $admin;

    private User $person;

    private User $second;

    private int $main;

    private int $other;

    protected function setUp(): void
    {
        parent::setUp();
        $tenantId = (int) DB::table('users')->where('status', 1)->where('role', 'employee')->whereNotNull('tenant_id')
            ->whereIn('tenant_id', DB::table('users')->where('role', 'admin')->where('status', 1)->select('tenant_id'))
            ->groupBy('tenant_id')->havingRaw('COUNT(*) >= 5')->orderBy('tenant_id')->value('tenant_id');
        $this->tenant = Tenant::findOrFail($tenantId);
        app()->instance('current_tenant', $this->tenant);
        DB::beginTransaction();
        $this->feature(true);
        $this->admin = User::where('role', 'admin')->where('status', 1)->firstOrFail();
        $this->actingAs($this->admin)->withSession(['tenant_id' => $tenantId]);
        $this->main = (int) app(GroupCompanies::class)->main($this->tenant)->id;
        $this->other = (int) app(GroupCompanies::class)->create($this->tenant, ['name' => 'PHPUnit Group Co', 'state' => 'Maharashtra'], null, 1)->id;

        // Every second employee works for the other company.
        $people = User::where('role', '!=', 'admin')->where('status', 1)->whereIn('id', UserJobDetail::query()->select('user_id'))->orderBy('id')->get();
        DB::table('user_job_details')->where('tenant_id', $tenantId)->update(['company_id' => null]);
        $moved = $people->filter(fn (User $u, int $i) => $i % 2 === 0)->pluck('id')->all();
        DB::table('user_job_details')->whereIn('user_id', $moved)->update(['company_id' => $this->other]);
        DB::table('monthly_payrolls')->where('tenant_id', $tenantId)->whereIn('user_id', $moved)->update(['company_id' => $this->other]);
        [$this->person, $this->second] = [$people[0], $people[1]];
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        app()->instance('current_tenant', $this->tenant);
        app(FeatureService::class)->bust((int) $this->tenant->id);
        parent::tearDown();
    }

    private function feature(bool $on, string $key = 'group_companies'): void
    {
        $by = DB::table('super_admins')->value('id');
        DB::table('tenant_feature_overrides')->updateOrInsert(['tenant_id' => $this->tenant->id, 'feature_key' => $key], ['is_enabled' => $on, 'overridden_by' => $by]);
        app(FeatureService::class)->bust((int) $this->tenant->id);
    }

    /** The report's file as text, for last month, or null when this company may not open the report. */
    private function report(string $key, ?int $company): ?string
    {
        try {
            $period = ReportCatalog::periodQuery(ReportCatalog::periodsFor($key)[0] ?? null, CarbonImmutable::now());
            $file = app(ReportFileGenerator::class)->generateFor($key, $period, ReportCatalog::filterQuery(['company_id' => $company]), $this->admin, $this->tenant);
        } catch (ReportScheduleException $e) {
            $this->assertStringContainsString('403', $e->getMessage(), $key);

            return null;
        }
        if (! str_ends_with($file['filename'], '.xlsx')) {
            return $file['content'];
        }
        $path = tempnam(sys_get_temp_dir(), 'gcr');
        file_put_contents($path, $file['content']);
        $zip = new \ZipArchive;
        $zip->open($path);
        $text = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $text .= str_ends_with((string) $zip->getNameIndex($i), '.xml') ? str_replace('</row>', "</row>\n", (string) $zip->getFromIndex($i)) : '';
        }
        $zip->close();
        unlink($path);

        return $text;
    }

    /** @return array<int, string> lines of a report that name an employee */
    private function lines(string $text): array
    {
        $ids = User::whereNotNull('employee_id')->pluck('employee_id')->filter()->map(fn ($id) => preg_quote((string) $id, '/'))->implode('|');

        return array_values(preg_grep('/(?<![\w-])('.$ids.')(?![\w-])/', explode("\n", $text)) ?: []);
    }

    public function test_every_report_shows_only_the_chosen_company(): void
    {
        $inside = User::whereIn('id', UserJobDetail::where('company_id', $this->other)->select('user_id'))->whereNotNull('employee_id')->pluck('employee_id')->filter()->all();
        $outside = User::whereNotIn('id', UserJobDetail::where('company_id', $this->other)->select('user_id'))->whereNotNull('employee_id')->pluck('employee_id')->filter()->all();
        $names = fn (array $lines, array $ids) => preg_grep('/(?<![\w-])('.implode('|', array_map(fn ($id) => preg_quote((string) $id, '/'), $ids)).')(?![\w-])/', $lines);
        $checked = [];

        foreach (ReportCatalog::availableFor($this->admin) as $group) {
            foreach (array_keys($group['reports'] ?? $group) as $key) {
                if (\Illuminate\Support\Str::startsWith((string) $key, self::SHARED)) {
                    continue;
                }
                $all = $this->report($key, null);
                if ($all === null) {
                    continue;
                }
                $mine = $this->lines((string) $this->report($key, $this->other));
                $rest = $this->lines((string) $this->report($key, $this->main));
                // A task names its giver and a shift swap both people, so those lines may name the other company too.
                if (! in_array($key, ['task.monthly-task-detail', 'attendance.shift-requests', 'task.day-wise'], true)) {
                    $this->assertSame([], array_values($names($mine, $outside)), "{$key}: other company shows people of the main one");
                    $this->assertSame([], array_values($names($rest, $inside)), "{$key}: main company shows people of the other one");
                }
                if (in_array($key, self::ONE_ROW_PER_PERSON, true)) {
                    $this->assertCount(count($this->lines($all)), [...$mine, ...$rest], "{$key}: rows lost or doubled");
                }
                $this->assertSame([], $this->lines((string) $this->report($key, 999999999)), "{$key}: an unknown company has nobody");
                $checked[$key] = count($mine).'+'.count($rest);
            }
        }
        $this->assertGreaterThan(15, count($checked));
        $this->assertGreaterThan(5, count(array_filter($checked, fn ($n) => ! str_starts_with($n, '0+') && ! str_ends_with($n, '+0'))), json_encode($checked));
    }

    public function test_report_pages_have_the_filter_only_with_the_feature(): void
    {
        $pages = [
            route('report.attendance.day.index'), route('report.attendance.detail.index'), route('report.attendance.hourly.index'), route('report.attendance.overall.index'),
            route('report.attendance.detailed.index'), route('report.attendance.summary.index'), route('report.attendance.branch-wise'), route('report.attendance.punches.index'),
            route('report.attendance.shift-monthly.index'), route('report.attendance.shift-changes.index'), route('report.attendance.shift-requests.index'), route('report.overtime.monthly.index'),
            route('report.leave.show', 'balance'), route('report.leave.show', 'register'), route('report.leave.show', 'summary'), route('report.leave.show', 'regularization'), route('report.leave.show', 'wfh-travel'),
            route('report.payroll.show', 'monthly'), route('report.payroll.show', 'structure'), route('report.payroll.show', 'loan'), route('report.payroll.show', 'summary'),
            route('expense.reports.show', 'register'), route('expense.reports.show', 'summary'), route('expense.reports.show', 'ageing'),
            route('report.asset.register.index'), route('report.asset.employee-wise.index'), route('report.asset.warranty-expiry.index'),
            route('report.site-visit.day-wise.index'), route('report.site-visit.monthly.index'),
            route('report.task-project.index'), route('report.task.day-wise'), route('report.task.employee-date-wise'), route('report.task.employee-monthly'), route('report.task.monthly-task-detail'),
            route('monthly-payrolls.index'),
        ];
        $opened = 0;
        foreach ([true, false] as $on) {
            $this->feature($on);
            foreach ($pages as $url) {
                $response = $this->get($url.'?company='.$this->other);
                if ($response->status() === 302 || $response->status() === 403) {
                    continue; // module not in this company's plan
                }
                $opened++;
                $html = (string) $response->assertOk()->getContent();
                $this->assertSame($on ? 1 : 0, substr_count($html, 'name="company"'), $url);
                $on ? $this->assertMatchesRegularExpression('/value="'.$this->other.'"\s+selected/', $html, $url) : null;
            }
        }
        $this->assertGreaterThan(40, $opened);
    }

    public function test_payroll_report_goes_by_the_company_on_the_payslip(): void
    {
        $slip = MonthlyPayroll::whereNotNull('user_id')->whereHas('user', fn ($q) => $q->whereNotNull('employee_id'))->latest('id')->first();
        if (! $slip) {
            $this->markTestSkipped('Needs a payslip.');
        }
        // Moved to the other company later: the old payslip stays with the main one.
        DB::table('monthly_payrolls')->where('id', $slip->id)->update(['company_id' => $this->main, 'company_details' => json_encode(['name' => 'Name on the payslip'])]);
        DB::table('user_job_details')->where('user_id', $slip->user_id)->update(['company_id' => $this->other]);
        $rows = fn (int $company) => $this->get(route('report.payroll.show', ['monthly', 'month' => $slip->payroll_month, 'company' => $company]))->assertOk()->viewData('rows');

        $line = collect($rows($this->main))->first(fn ($r) => $r[0] === $slip->user->employee_id && $r[2] === 'Name on the payslip');
        $this->assertNotNull($line);
        $this->assertNotContains($slip->user->employee_id, array_column($rows($this->other), 0));
    }

    public function test_dashboard_splits_into_the_companies(): void
    {
        $all = app(AdminDashboard::class)->build();
        $mine = app(AdminDashboard::class)->build($this->other);
        $rest = app(AdminDashboard::class)->build($this->main);
        $this->assertGreaterThan(0, $mine['active_employees']);
        foreach (['total_employees', 'active_employees', 'inactive_employees', 'monthly_joinings', 'present_today', 'absent_today', 'on_leave_today', 'totalExpenses', 'totalAmount', 'currentBalance'] as $key) {
            if (isset($all[$key])) {
                $this->assertEqualsWithDelta($all[$key], $mine[$key] + $rest[$key], 0.01, $key);
            }
        }
        foreach (['expense', 'payroll', 'loan_other'] as $line) {
            foreach ($all['company_overview_trend'][$line] as $i => $amount) {
                $this->assertEqualsWithDelta($amount, $mine['company_overview_trend'][$line][$i] + $rest['company_overview_trend'][$line][$i], 0.05, "trend {$line}");
            }
        }
        foreach (['loan_snapshot' => ['active_count', 'outstanding', 'pending'], 'overtime_snapshot' => ['approved_hours', 'pending']] as $card => $keys) {
            foreach ($all[$card] ? $keys : [] as $key) {
                $this->assertEqualsWithDelta($all[$card][$key], $mine[$card][$key] + $rest[$card][$key], 0.01, "{$card} {$key}");
            }
        }
        $sum = fn (array $data) => collect($data['pending_approvals'])->sum('count');
        $this->assertSame($sum($all), $sum($mine) + $sum($rest));
        $this->assertEquals($all['department_distribution']->sum('users_count'), $mine['department_distribution']->sum('users_count') + $rest['department_distribution']->sum('users_count'));
    }

    public function test_dashboard_selector_and_the_mobile_dashboard(): void
    {
        $html = $this->get(route('dashboard', ['company' => $this->other, 'range' => 'this_month']))->assertOk()
            ->assertSee('PHPUnit Group Co')->assertViewHas('active_employees', app(AdminDashboard::class)->build($this->other)['active_employees'])->getContent();
        $this->assertStringContainsString('class="dash-company"', $html);
        $this->assertStringContainsString('range=today', $html);
        $this->assertMatchesRegularExpression('/company='.$this->other.'&amp;range=today/', $html, 'the period links keep the company');

        // The app never sent ?company=, so its dashboard stays the whole tenant with the same keys.
        request()->merge(['company' => $this->other]);
        $mobile = app(AdminDashboardPayload::class)->build();
        $this->assertSame(app(AdminDashboard::class)->build()['active_employees'], $mobile['employees']['active']);
        $this->assertArrayNotHasKey('company', $mobile);

        $this->feature(false);
        $this->get(route('dashboard', ['company' => $this->other]))->assertOk()->assertDontSee('class="dash-company"', false)
            ->assertViewHas('active_employees', User::where('status', 1)->where('role', '!=', 'admin')->count());
    }

    public function test_scheduled_report_for_one_company(): void
    {
        $post = fn (mixed $company) => $this->postJson(route('report.schedules.store'), [
            'name' => 'PHPUnit company schedule', 'report_key' => 'leave.balance', 'frequency' => 'daily', 'send_time' => '09:00',
            'recipients_text' => 'one@example.com', 'company_id' => $company,
        ]);
        $post(999999999)->assertStatus(422)->assertJsonValidationErrors('company_id');
        $post($this->other)->assertOk();
        $schedule = ReportSchedule::where('name', 'PHPUnit company schedule')->firstOrFail();
        $this->assertSame(['company_id' => $this->other], $schedule->filters);
        $this->get(route('report.schedules.index'))->assertOk()->assertSee('name="company_id"', false)->assertSee('· PHPUnit Group Co');

        $file = app(ReportFileGenerator::class)->generate($schedule, $this->admin, $this->tenant, CarbonImmutable::now());
        $this->assertStringNotContainsString((string) $this->second->employee_id, $file['content']);

        // Turned off later: it stops with a reason instead of sending everyone's data.
        $this->feature(false);
        $this->expectException(ReportScheduleException::class);
        app(ReportFileGenerator::class)->generate($schedule, $this->admin, $this->tenant, CarbonImmutable::now());
    }

    public function test_broadcast_to_companies(): void
    {
        $this->feature(true, 'broadcast');
        $resolver = app(BroadcastAudienceResolver::class);
        $everyone = $resolver->queryFor(['all' => true])->count();
        $mine = $resolver->queryFor(['company_ids' => [$this->other]])->pluck('id');
        $rest = $resolver->queryFor(['company_ids' => [(string) $this->main]])->pluck('id');
        $this->assertTrue($mine->contains($this->person->id) && ! $mine->contains($this->second->id));
        $this->assertTrue($rest->contains($this->second->id) && $rest->contains($this->admin->id));
        $this->assertSame($everyone, $mine->count() + $rest->count());
        $this->assertSame($everyone, $resolver->queryFor(['company_ids' => [$this->main, $this->other]])->count());
        $this->assertSame(0, $resolver->queryFor(['company_ids' => [999999999]])->count());
        $this->assertTrue($resolver->queryFor(['company_ids' => [$this->other], 'user_ids' => [$this->second->id]])->pluck('id')->contains($this->second->id));
        $managers = User::where('status', 1)->where('role', 'manager')->pluck('id');
        $this->assertEqualsCanonicalizing($mine->intersect($managers)->values()->all(), $resolver->queryFor(['company_ids' => [$this->other], 'role' => ['manager']])->pluck('id')->all());

        $this->postJson(route('broadcast.preview-count'), ['company_ids' => [$this->other]])->assertOk()->assertJsonPath('recipient_count', $mine->count());
        $this->postJson(route('broadcast.store'), ['title' => 'x', 'body' => 'x', 'company_ids' => [999999999]])->assertStatus(422);
        $this->get(route('broadcast.index'))->assertOk()->assertSee('<select name="company_ids[]"', false);

        $this->feature(false);
        $this->get(route('broadcast.index'))->assertOk()->assertDontSee('<select name="company_ids[]"', false);
        $this->postJson(route('broadcast.store'), ['title' => 'x', 'body' => 'x', 'company_ids' => [$this->other]])->assertStatus(422);
    }

    public function test_people_without_job_details_belong_to_the_main_company(): void
    {
        DB::table('user_job_details')->where('user_id', $this->second->id)->delete();
        $companies = app(EmployeeCompany::class);
        $joined = fn (int $id) => $companies->onlyStored(DB::table('users as u')->leftJoin('user_job_details as uj', 'uj.user_id', '=', 'u.id')->where('u.id', $this->second->id), 'uj.company_id', $id)->count();
        $this->assertSame([1, 0], [$joined($this->main), $joined($this->other)]);
        $this->assertSame([1, 0], [$companies->only(User::where('id', $this->second->id), 'users.id', $this->main)->count(), $companies->only(User::where('id', $this->second->id), 'users.id', $this->other)->count()]);
        $this->assertNull($companies->picked(''));
        $this->assertNull($companies->picked(['x']));
        $this->assertNull($companies->picked('all'));
    }
}
