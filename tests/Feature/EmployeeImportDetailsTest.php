<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\User\EmployeeImportDetails;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Import Employees, full-details plan phase 3: role / personal / address columns are
 * read, matched by name or id/code and checked (EmployeeImportDetails). Uses the
 * shared languages / countries / states / cities lists of the dev DB (read only);
 * the one employee it creates (for "Aadhaar already used") is removed in tearDown.
 */
class EmployeeImportDetailsTest extends TestCase
{
    private User $admin;
    private string $tag;
    private EmployeeImportDetails $details;
    private ?string $originalMode = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::withoutGlobalScopes()->where('role', 'admin')->where('status', 1)->whereNotNull('tenant_id')->orderBy('id')->firstOrFail();
        $this->tag = uniqid();
        $this->details = new EmployeeImportDetails();
        if (\Schema::hasColumn('tenants', 'employee_id_mode')) {
            $this->originalMode = DB::table('tenants')->where('id', $this->admin->tenant_id)->value('employee_id_mode');
            DB::table('tenants')->where('id', $this->admin->tenant_id)->update(['employee_id_mode' => 'auto']);
        }
    }

    protected function tearDown(): void
    {
        $ids = User::withoutGlobalScopes()->where('email', 'like', "%.{$this->tag}@phpunit.test")->pluck('id');
        DB::table('user_basic_details')->whereIn('user_id', $ids)->delete();
        DB::table('user_locations')->whereIn('user_id', $ids)->delete();
        DB::table('audit_logs')->whereIn('entity_type', ['users', 'user_basic_details', 'user_locations'])->whereIn('entity_id', $ids)->delete();
        User::withoutGlobalScopes()->whereIn('id', $ids)->forceDelete();
        if ($this->originalMode !== null) {
            DB::table('tenants')->where('id', $this->admin->tenant_id)->update(['employee_id_mode' => $this->originalMode]);
        }
        parent::tearDown();
    }

    /** @param array<string,string> $cells */
    private function check(array $cells): array
    {
        $row = array_fill_keys(EmployeeImportDetails::FIELDS, '');

        return $this->details->check(array_merge($row, $cells), (int) $this->admin->tenant_id);
    }

    private function state(): object
    {
        // a state with a city whose name is used in no other state
        return DB::table('states as s')->join('cities as c', 'c.state_code', '=', 's.state_code')
            ->where('s.status', 1)->where('c.status', 1)
            ->whereNotIn('c.name', DB::table('cities')->select('name')->groupBy('name')->havingRaw('count(*) > 1'))
            ->orderBy('s.state_code')->first(['s.name', 's.state_code', 's.country_code', 'c.name as city', 'c.city_code']);
    }

    public function test_names_and_codes_store_the_same_values(): void
    {
        $st = $this->state();
        $country = DB::table('countries')->where('country_code', $st->country_code)->value('name');
        $langs = DB::table('languages')->where('status', 1)->orderBy('id')->limit(2)->get(['id', 'name']);
        $pan = 'ZQXYZ'.random_int(1000, 9999).'Q'; // a PAN no employee has

        [$byName, $p1] = $this->check([
            'role' => 'hr', 'gender' => 'female', 'marital_status' => 'Married', 'blood_group' => 'o +ve',
            'dob' => '15-08-1995', 'language_1' => strtolower($langs[0]->name), 'language_2' => $langs[1]->name ?? '',
            'country' => strtoupper($country), 'state' => ucwords(strtolower($st->name)), 'city' => "  {$st->city} ",
            'pan_no' => strtolower($pan), 'pin_code' => '110001.0',
        ]);
        [$byCode, $p2] = $this->check([
            'role' => 'HR', 'gender' => 'f', 'marital_status' => 'married', 'blood_group' => 'O+',
            'dob' => '34926', 'language_1' => $langs->pluck('id')->implode(', '),
            'country' => (string) $st->country_code, 'state' => (string) $st->state_code, 'city' => (string) $st->city_code,
            'pan_no' => $pan, 'pin_code' => '110001',
        ]);

        $this->assertSame([], $p1);
        $this->assertSame([], $p2);
        $this->assertSame($byName, $byCode);
        $this->assertSame('hr', $byName['role']);
        $this->assertSame('f', $byName['gender']);
        $this->assertSame('married', $byName['marital_status']);
        $this->assertSame('O+', $byName['blood_group']);
        $this->assertSame('1995-08-15', $byName['dob']);
        $this->assertSame($langs->pluck('id')->map(fn ($id) => (string) $id)->all(), $byName['language']);
        $this->assertSame([(int) $st->country_code, (int) $st->state_code, (int) $st->city_code], [$byName['country'], $byName['state'], $byName['city']]);
        $this->assertSame($pan, $byName['pan_no']);
        $this->assertSame('110001', $byName['pin_code']);
        $this->assertSame('Indian', $byName['nationality']);
    }

    public function test_blank_row_defaults(): void
    {
        [$out, $problems] = $this->check([]);
        $this->assertSame([], $problems);
        $this->assertSame('employee', $out['role']);
        $this->assertSame([], $out['language']);
        $this->assertNull($out['gender']);
        $this->assertNull($out['dob']);
        $this->assertSame([null, null, null], [$out['country'], $out['state'], $out['city']]);
    }

    public function test_date_formats(): void
    {
        foreach (['15-08-1995', '15/08/1995', '15.08.1995', '1995-08-15', '15-8-1995', '34926'] as $typed) {
            $this->assertSame('1995-08-15', $this->details->date($typed), $typed);
        }
        foreach (['31-02-1995', '15-13-1995', 'yesterday', '08-15-1995', now()->addDay()->format('d-m-Y'), '01-01-1890'] as $typed) {
            $this->assertFalse($this->details->date($typed), $typed);
        }
        $this->assertNull($this->details->date(''));
    }

    public function test_country_and_state_are_filled_in_from_a_unique_city(): void
    {
        $st = $this->state();
        [$out, $problems] = $this->check(['city' => $st->city]);
        $this->assertSame([], $problems);
        $this->assertSame([(int) $st->country_code, (int) $st->state_code, (int) $st->city_code], [$out['country'], $out['state'], $out['city']]);
    }

    public function test_a_city_name_used_in_two_states_needs_the_state(): void
    {
        $twice = DB::table('cities')->select('name')->groupBy('name')->havingRaw('count(distinct state_code) > 1')->value('name');
        if (! $twice) {
            $this->markTestSkipped('No city name is used in two states.');
        }
        $hits = DB::table('cities as c')->join('states as s', 's.state_code', '=', 'c.state_code')->where('c.name', $twice)
            ->orderBy('c.city_code')->get(['c.city_code', 's.name as state', 's.state_code']);

        [, $problems] = $this->check(['city' => $twice]);
        $this->assertCount(1, $problems);
        $this->assertStringContainsString("City {$twice} is in more than one state", $problems[0]);
        $this->assertStringContainsString('fill the State column', $problems[0]);

        $last = $hits->last();
        [$out, $problems] = $this->check(['state' => $last->state, 'city' => strtolower($twice)]);
        $this->assertSame([], $problems);
        $this->assertSame((int) $last->state_code, $out['state']);
        $this->assertSame((int) $last->city_code, $out['city']);
    }

    public function test_wrong_choices_are_refused_with_names_in_the_message(): void
    {
        $st = $this->state();
        $other = DB::table('cities')->where('state_code', '!=', $st->state_code)->where('status', 1)->orderBy('city_code')->first(['name', 'city_code']);

        // a code from another state: the message shows the city's name
        [, $problems] = $this->check(['state' => $st->name, 'city' => (string) $other->city_code]);
        $this->assertSame(["City {$other->name} is not in state {$st->name}."], $problems);

        [, $problems] = $this->check([
            'role' => 'Admin', 'gender' => 'X', 'marital_status' => 'Engaged', 'blood_group' => 'Z+',
            'dob' => '31-02-1995', 'language_1' => 'Klingon', 'state' => 'Atlantis',
        ]);
        $this->assertSame([
            'Role must be Employee, Manager or HR (blank = Employee).',
            'Gender must be Male, Female or Other.',
            'Marital Status must be Single, Married, Widow or Divorced.',
            'Blood Group must be one of A+, A-, B+, B-, AB+, AB-, O+, O-.',
            'Date of Birth must be a past date written as DD-MM-YYYY (e.g. 15-08-1995).',
            'Language Klingon was not found. Pick one from the list.',
            'State Atlantis was not found.',
        ], $problems);
    }

    public function test_format_rules_match_the_wizard(): void
    {
        [, $problems] = $this->check([
            'personal_email' => 'not-an-email', 'alternate_phone' => '12345', 'aadhaar_no' => '12345678901',
            'pan_no' => 'ABC', 'pin_code' => '1100', 'father_name' => 'Al', 'about' => 'hi',
        ]);
        $text = implode(' | ', $problems);
        foreach (['Personal Email', 'Alternate Phone', 'Aadhaar No', 'PAN No', 'Pin Code', "Father's Name", 'About'] as $label) {
            $this->assertStringContainsString($label, $text);
        }
        $this->assertCount(7, $problems);
    }

    private function employeeWithAadhaar(string $aadhaar): User
    {
        $user = (new User())->forceFill([
            'name' => 'Aadhaar Holder', 'employee_id' => 'ZQA-'.random_int(10000, 99999),
            'email' => "holder.{$this->tag}@phpunit.test", 'contact' => (string) random_int(6000000000, 9999999999),
            'password' => bcrypt('secret1'), 'status' => 1, 'role' => 'employee', 'tenant_id' => $this->admin->tenant_id,
        ]);
        $user->save();
        DB::table('user_basic_details')->insert([
            'user_id' => $user->id, 'tenant_id' => $this->admin->tenant_id, 'aadhaar_no' => $aadhaar,
            'pan_no' => 'ZQPAN'.random_int(1000, 9999).'Z', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $user;
    }

    public function test_aadhaar_and_pan_of_another_employee_are_refused(): void
    {
        $aadhaar = (string) random_int(100000000000, 999999999999);
        $holder = $this->employeeWithAadhaar($aadhaar);
        $pan = DB::table('user_basic_details')->where('user_id', $holder->id)->value('pan_no');

        [, $problems] = $this->check(['aadhaar_no' => $aadhaar, 'pan_no' => strtolower($pan)]);
        $this->assertSame([
            "Aadhaar No is already used by Aadhaar Holder ({$holder->employee_id}).",
            "PAN No is already used by Aadhaar Holder ({$holder->employee_id}).",
        ], $problems);
    }

    // ------------------------------------------------------------- through the upload

    private function csv(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'imp').'.csv';
        $h = fopen($path, 'w');
        foreach ($rows as $r) {
            fputcsv($h, $r);
        }
        fclose($h);

        return new UploadedFile($path, 'employees.csv', 'text/csv', null, true);
    }

    private function mobile(): string
    {
        do {
            $m = (string) random_int(6000000000, 9999999999);
        } while (User::withoutGlobalScopes()->where('contact', $m)->exists());

        return $m;
    }

    public function test_upload_checks_detail_columns_and_repeats_and_imports_nothing(): void
    {
        $aadhaar = (string) random_int(100000000000, 999999999999);
        $rows = [
            ['Name*', 'Email', 'Mobile No.', 'Password', 'Role', "Father's Name", 'Date of Birth (DD-MM-YYYY)', 'Aadhaar No', 'City'],
            ['Detail One', "d1.{$this->tag}@phpunit.test", $this->mobile(), 'secret1', 'Manager', 'Ramesh Kumar', '01-01-1990', $aadhaar, ''],
            ['Detail Two', "d2.{$this->tag}@phpunit.test", $this->mobile(), 'secret2', 'Admin', 'Ramesh Kumar', '01-01-2990', $aadhaar, 'Atlantis'],
        ];

        $res = $this->actingAs($this->admin)->postJson(route('employee.import'), ['file' => $this->csv($rows)])->assertStatus(422);
        $errors = $res->json('errors');
        $this->assertSame([3], array_column($errors, 'row'));
        $this->assertSame([
            'Role must be Employee, Manager or HR (blank = Employee).',
            'Date of Birth must be a past date written as DD-MM-YYYY (e.g. 15-08-1995).',
            'City Atlantis was not found.',
            'Aadhaar No is repeated in row 2.',
        ], $errors[0]['messages']);
        $this->assertSame(0, User::withoutGlobalScopes()->where('email', 'like', "%.{$this->tag}@phpunit.test")->count());
    }

    public function test_a_file_with_every_template_column_still_imports(): void
    {
        $st = $this->state();
        $header = array_values(\App\Services\User\EmployeeImportTemplate::COLUMNS);
        $row = array_fill_keys(array_keys(\App\Services\User\EmployeeImportTemplate::COLUMNS), '');
        $row = array_merge($row, [
            'name' => 'Detail Full', 'email' => "full.{$this->tag}@phpunit.test", 'contact' => $this->mobile(), 'password' => 'secret1',
            'role' => 'Employee', 'gender' => 'Male', 'dob' => '15-08-1995', 'state' => $st->name, 'city' => $st->city,
        ]);

        $this->actingAs($this->admin)->postJson(route('employee.import'), ['file' => $this->csv([$header, array_values($row)])])
            ->assertOk()->assertJson(['success' => true]);
        $this->assertSame(1, User::withoutGlobalScopes()->where('email', "full.{$this->tag}@phpunit.test")->count());
    }

    public function test_every_template_column_is_read_back(): void
    {
        $path = app(\App\Services\User\EmployeeImportTemplate::class)->build((int) $this->admin->tenant_id);
        try {
            $rows = app(\App\Services\User\EmployeeImportService::class)->readRows(new UploadedFile($path, "t.xlsx", null, null, true));
        } finally {
            @unlink($path);
        }
        $this->assertCount(1, $rows);
        $sample = $rows[2];
        $this->assertSame("Rahul Sharma", $sample["name"]);
        $this->assertSame("15-08-1995", $sample["dob"]);
        $this->assertSame("Suresh Sharma", $sample["father_name"]);
        $this->assertNotSame("", $sample["city"]);
        // the sample row itself passes the detail checks
        [$out, $problems] = $this->details->check($sample, (int) $this->admin->tenant_id);
        $this->assertSame([], array_values(array_filter($problems, fn ($p) => ! str_contains($p, "Personal Email"))));
        $this->assertNotNull($out["city"]);
    }
}
