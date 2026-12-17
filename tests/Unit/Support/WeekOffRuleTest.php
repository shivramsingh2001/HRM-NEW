<?php

namespace Tests\Unit\Support;

use App\Support\WeekOffPredicate;
use App\Support\WeekOffRule;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class WeekOffRuleTest extends TestCase
{
    public function test_week_of_month_and_last(): void
    {
        $this->assertSame(1, WeekOffRule::weekOfMonth(Carbon::parse('2027-01-07')));
        $this->assertSame(2, WeekOffRule::weekOfMonth(Carbon::parse('2027-01-08')));
        $this->assertSame(5, WeekOffRule::weekOfMonth(Carbon::parse('2027-01-29')));
        $this->assertTrue(WeekOffRule::isLastOfMonth(Carbon::parse('2027-01-25')));
        $this->assertFalse(WeekOffRule::isLastOfMonth(Carbon::parse('2027-01-24')));
    }

    public function test_second_and_fourth_saturday_in_month_with_five_saturdays(): void
    {
        // Jan 2027: Saturdays 2, 9, 16, 23, 30
        $this->assertSame(['2027-01-09', '2027-01-23'], WeekOffRule::datesInMonth('Saturday', [2, 4], 2027, 1));
    }

    public function test_month_starting_on_saturday(): void
    {
        // May 2027 starts on a Saturday: 1, 8, 15, 22, 29
        $this->assertSame(['2027-05-08', '2027-05-22'], WeekOffRule::datesInMonth('Saturday', [2, 4], 2027, 5));
        $this->assertSame(['2027-05-29'], WeekOffRule::datesInMonth('Saturday', ['last'], 2027, 5));
    }

    public function test_last_in_february_with_four_saturdays(): void
    {
        // Feb 2027: Saturdays 6, 13, 20, 27 — the 4th is also the last
        $this->assertSame(['2027-02-27'], WeekOffRule::datesInMonth('Saturday', ['last'], 2027, 2));
        $this->assertSame([], WeekOffRule::datesInMonth('Saturday', [5], 2027, 2));
    }

    public function test_every_week_when_empty(): void
    {
        $this->assertCount(5, WeekOffRule::datesInMonth('Sunday', null, 2027, 1));
        $this->assertCount(5, WeekOffRule::datesInMonth('Sunday', '[]', 2027, 1));
        $this->assertTrue(WeekOffRule::everyWeek(null));
        $this->assertNull(WeekOffRule::forStorage([]));
    }

    public function test_normalize_and_labels(): void
    {
        $this->assertSame([2, 4, 'last'], WeekOffRule::normalize(['last', '4', 2, 2, 9, 'x']));
        $this->assertSame([2, 4], WeekOffRule::normalize('[4,2]'));
        $this->assertSame([2, 4], WeekOffRule::normalize('2,4'));      // Assign Shift select value
        $this->assertSame(['last'], WeekOffRule::normalize('last'));
        $this->assertSame([], WeekOffRule::normalize(''));
        $this->assertSame('Saturday (2nd & 4th)', WeekOffRule::label('Saturday', [2, 4]));
        $this->assertSame('Saturday (1st, 3rd & last)', WeekOffRule::label('Saturday', [1, 3, 'last']));
        $this->assertSame('Sunday', WeekOffRule::label('Sunday', null));
    }

    public function test_predicate_respects_weeks_of_month(): void
    {
        $rows = collect([
            (object) ['off_type' => 'day_based', 'day_name' => 'Sunday', 'start_date' => null, 'end_date' => null, 'status' => 1, 'weeks_of_month' => null],
            // raw DB row: JSON string, as DB::table() returns it
            (object) ['off_type' => 'day_based', 'day_name' => 'Saturday', 'start_date' => null, 'end_date' => null, 'status' => 1, 'weeks_of_month' => '[2,4]'],
        ]);

        $this->assertTrue(WeekOffPredicate::isWeekOff($rows, Carbon::parse('2027-01-03')));  // Sunday
        $this->assertTrue(WeekOffPredicate::isWeekOff($rows, Carbon::parse('2027-01-09')));  // 2nd Sat
        $this->assertTrue(WeekOffPredicate::isWeekOff($rows, Carbon::parse('2027-01-23')));  // 4th Sat
        $this->assertFalse(WeekOffPredicate::isWeekOff($rows, Carbon::parse('2027-01-02'))); // 1st Sat
        $this->assertFalse(WeekOffPredicate::isWeekOff($rows, Carbon::parse('2027-01-30'))); // 5th Sat
    }

    public function test_predicate_old_rows_without_column_still_every_week(): void
    {
        $rows = collect([(object) ['off_type' => 'day_based', 'day_name' => 'Saturday', 'start_date' => null, 'end_date' => null, 'status' => 1]]);

        $this->assertTrue(WeekOffPredicate::isWeekOff($rows, Carbon::parse('2027-01-02')));
    }
}
