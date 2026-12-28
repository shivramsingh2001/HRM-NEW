<?php

namespace Tests\Feature;

use App\Models\Holiday;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** /holidays: Year + Month filter, current year by default, in date order. */
class HolidayListFilterTest extends TestCase
{
    private int $tenantId;

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();

        $admin = User::withoutGlobalScopes()->where('role', 'admin')->where('status', 1)->whereNotNull('tenant_id')->orderBy('id')->firstOrFail();
        $this->tenantId = (int) $admin->tenant_id;
        app()->instance('current_tenant', Tenant::find($this->tenantId));
        $this->withoutMiddleware(\App\Http\Middleware\EnsureFeatureEnabled::class);
        $this->actingAs($admin)->withSession(['tenant_id' => $this->tenantId]);
        DB::table('holidays')->where('tenant_id', $this->tenantId)->delete(); // rolled back
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function holiday(string $name, string $from, ?string $to = null): void
    {
        Holiday::create(['tenant_id' => $this->tenantId, 'name' => $name, 'start_date' => $from, 'end_date' => $to ?? $from, 'status' => 1]);
    }

    /** @return string[] */
    private function names(array $query = []): array
    {
        return $this->get(route('holiday.index', $query))->assertOk()->viewData('holidays')->pluck('name')->all();
    }

    public function test_opens_on_the_current_year_with_january_first(): void
    {
        $y = now()->year;
        $this->holiday('Christmas', "$y-12-25");
        $this->holiday('Republic', "$y-01-26");
        $this->holiday('August', "$y-08-15");
        $this->holiday('Old', ($y - 1).'-08-15');

        $this->assertSame(['Republic', 'August', 'Christmas'], $this->names());
        $this->assertSame(['Old'], $this->names(['year' => $y - 1]));
        $this->assertSame(['August'], $this->names(['year' => $y, 'month' => 8]));
        $this->assertSame([], $this->names(['year' => $y, 'month' => 2]));
        $this->get(route('holiday.index', ['month' => 2]))->assertSee("No holidays in February $y.");
        $this->assertSame(['Republic', 'August', 'Christmas'], $this->names(['year' => 'abc', 'month' => 99]));
        $this->assertSame([$y + 1, $y, $y - 1], $this->get(route('holiday.index'))->viewData('years'));
    }

    public function test_a_holiday_over_new_year_is_in_both_years(): void
    {
        $y = now()->year;
        $this->holiday('New Year break', "$y-12-30", ($y + 1).'-01-02');

        $this->assertSame(['New Year break'], $this->names());
        $this->assertSame(['New Year break'], $this->names(['year' => $y + 1, 'month' => 1]));
        $this->assertSame([], $this->names(['year' => $y, 'month' => 11]));
    }

    public function test_page_opens_with_no_holidays(): void
    {
        $this->assertSame([], $this->names());
    }
}
