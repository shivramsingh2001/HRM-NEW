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
        $ids = $ids->merge(User::withoutGlobalScopes()->where('email', "wizard.{$this->tag}@example.test")->pluck('id'));
        DB::table('user_basic_details')->whereIn('user_id', $ids)->delete();
        DB::table('user_job_details')->whereIn('user_id', $ids)->delete();
        DB::table('user_locations')->whereIn('user_id', $ids)->delete();
        DB::table('user_bank_details')->whereIn('user_id', $ids)->delete();
        DB::table('biometric_enrollments')->whereIn('user_id', $ids)->delete(); // wizard-made user: roster sync
        DB::table('user_weekoffs')->whereIn('user_id', $ids)->delete();
        DB::table('audit_logs')->where(fn ($q) => $q->whereIn('subject_user_id', $ids)
            ->orWhere(fn ($q) => $q->where('entity_type', 'users')->whereIn('entity_id', $ids)))->delete();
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

    public function test_a_full_row_saves_role_personal_details_and_address(): void
    {
        $st = $this->state();
        $lang = DB::table('languages')->where('status', 1)->orderBy('id')->first(['id', 'name']);
        $aadhaar = (string) random_int(100000000000, 999999999999);
        $pan = 'ZQXYZ'.random_int(1000, 9999).'Q';
        $header = array_values(\App\Services\User\EmployeeImportTemplate::COLUMNS);
        $row = array_fill_keys(array_keys(\App\Services\User\EmployeeImportTemplate::COLUMNS), '');
        $row = array_merge($row, [
            'name' => 'Detail Full', 'email' => "full.{$this->tag}@phpunit.test", 'contact' => $this->mobile(), 'password' => 'secret1',
            'role' => 'Manager', 'personal_email' => "pfull.{$this->tag}@phpunit.test", 'alternate_phone' => '9123456780',
            'gender' => 'Female', 'dob' => '15-08-1995', 'blood_group' => 'B+', 'marital_status' => 'Married',
            'father_name' => 'Ramesh Kumar', 'mother_name' => 'Geeta Devi', 'aadhaar_no' => $aadhaar, 'pan_no' => strtolower($pan),
            'passport_number' => 'Z1234567', 'language_1' => $lang->name, 'nationality' => '', 'about' => 'Imported by a test',
            'country' => '', 'state' => $st->name, 'city' => $st->city, 'pin_code' => '110001',
            'permanent_address' => 'House 1, Village Road', 'current_address' => 'Flat 2, City Road',
            'bank_name' => 'State Bank of India', 'account_number' => '12345678901234567890', 'ifsc' => 'sbin0001234',
            'branch_name' => 'Main Branch', 'uan_no' => '100200300400', 'pf_no' => 'DLCPM0012345', 'esic_no' => '3100123456',
        ]);
        $plain = ['Name', 'Email', 'Mobile No', 'Password'];

        $this->actingAs($this->admin)->postJson(route('employee.import'), ['file' => $this->csv([$header, array_values($row)])])
            ->assertOk()->assertJson(['success' => true]);

        $user = User::withoutGlobalScopes()->where('email', "full.{$this->tag}@phpunit.test")->firstOrFail();
        $this->assertSame('manager', $user->role);
        $this->assertSame((int) $this->admin->tenant_id, (int) $user->tenant_id);

        $basic = DB::table('user_basic_details')->where('user_id', $user->id)->first();
        $this->assertSame((int) $this->admin->tenant_id, (int) $basic->tenant_id);
        $this->assertSame([
            "pfull.{$this->tag}@phpunit.test", '9123456780', 'f', '1995-08-15', 'B+', 'married', 'Ramesh Kumar', 'Geeta Devi',
            'Indian', 'Imported by a test', $aadhaar, $pan, 'Z1234567', json_encode([(string) $lang->id]),
        ], [
            $basic->personal_email, $basic->alternate_phone, $basic->gender, substr((string) $basic->dob, 0, 10), $basic->blood_group,
            $basic->marital_status, $basic->father_name, $basic->mother_name, $basic->nationality, $basic->about,
            $basic->aadhaar_no, $basic->pan_no, $basic->passport_number, $basic->language,
        ]);

        // codes, as the wizard stores them (country filled in from the state)
        $loc = DB::table('user_locations')->where('user_id', $user->id)->first();
        $this->assertSame([(int) $st->country_code, (int) $st->state_code, (int) $st->city_code, '110001', 'House 1, Village Road', 'Flat 2, City Road'],
            [(int) $loc->country, (int) $loc->state, (int) $loc->city, $loc->pincode, $loc->permanent_address, $loc->address]);

        $bank = DB::table('user_bank_details')->where('user_id', $user->id)->first();
        $this->assertSame(['State Bank of India', '12345678901234567890', 'SBIN0001234', 'Main Branch', '100200300400', 'DLCPM0012345', '3100123456'],
            [$bank->bank_name, $bank->account_number, $bank->ifsc, $bank->branch_name, $bank->uan_no, $bank->pf_no, $bank->esi_no]);
        $this->assertSame((int) $this->admin->tenant_id, (int) $bank->tenant_id);

        // the audit log tags every saved row as an import
        $sources = DB::table('audit_logs')->where('subject_user_id', $user->id)
            ->whereIn('entity_type', ['users', 'user_basic_details', 'user_locations', 'user_bank_details'])->where('action', 'like', '%.created')->pluck('source', 'entity_type');
        $this->assertSame(['import'], array_values(array_unique($sources->all())));
        $this->assertEqualsCanonicalizing(['users', 'user_basic_details', 'user_locations', 'user_bank_details'], $sources->keys()->all());

        // and a 4-column file still works: role employee, empty details like a wizard that skipped steps 2 and 4
        $this->actingAs($this->admin)->postJson(route('employee.import'), ['file' => $this->csv([$plain,
            ['Plain One', "plain.{$this->tag}@phpunit.test", $this->mobile(), 'secret1']])])->assertOk();
        $plainUser = User::withoutGlobalScopes()->where('email', "plain.{$this->tag}@phpunit.test")->firstOrFail();
        $this->assertSame('employee', $plainUser->role);
        $b = DB::table('user_basic_details')->where('user_id', $plainUser->id)->first();
        $this->assertSame(['Indian', '[]', null, null], [$b->nationality, $b->language, $b->gender, $b->aadhaar_no]);
        $l = DB::table('user_locations')->where('user_id', $plainUser->id)->first();
        $this->assertSame([null, null, null], [$l->country, $l->state, $l->city]);
        $this->assertNull(DB::table('user_bank_details')->where('user_id', $plainUser->id)->value('account_number'));
    }

    public function test_a_failed_file_saves_no_details(): void
    {
        $rows = [
            ['Name', 'Email', 'Mobile No', 'Password', 'Gender'],
            ['Fine Row', "fine.{$this->tag}@phpunit.test", $this->mobile(), 'secret1', 'Male'],
            ['Bad Row', "bad.{$this->tag}@phpunit.test", $this->mobile(), 'secret1', 'Robot'],
        ];
        $before = [DB::table('user_basic_details')->count(), DB::table('user_locations')->count()];
        $this->actingAs($this->admin)->postJson(route('employee.import'), ['file' => $this->csv($rows)])->assertStatus(422);
        $this->assertSame($before, [DB::table('user_basic_details')->count(), DB::table('user_locations')->count()]);
        $this->assertSame(0, User::withoutGlobalScopes()->where('email', 'like', "%.{$this->tag}@phpunit.test")->count());
    }

    public function test_joining_date_and_employment_type_are_checked(): void
    {
        foreach ([['15-08-2025', '2025-08-15'], ['45884', '2025-08-15'], [now()->addMonth()->format('d/m/Y'), now()->addMonth()->toDateString()], ['', null]] as [$typed, $stored]) {
            [$out, $problems] = $this->check(['joining_date' => $typed, 'employment_type' => $typed === '' ? '' : 'part time']);
            $this->assertSame([[], $stored, $typed === '' ? null : 'part-time'], [$problems, $out['joining_date'], $out['employment_type']]);
        }
        foreach (['31-02-2025', '15', 'soon'] as $wrong) {
            $this->assertSame(['Date of Joining must be a date written as DD-MM-YYYY (e.g. 15-08-2025).', 'Employment Type must be Full-Time, Part-Time or Contract.'],
                $this->check(['joining_date' => $wrong, 'employment_type' => 'Temp'])[1]);
        }
    }

    public function test_joining_date_and_employment_type_are_saved_only_when_given(): void
    {
        $user = fn (string $name) => tap((new User())->forceFill(['name' => $name, 'email' => "{$name}.{$this->tag}@phpunit.test", 'password' => 'x', 'role' => 'employee', 'status' => 1, 'tenant_id' => $this->admin->tenant_id]))->save();
        $job = function (User $for, array $cells) {
            $this->details->save($for, $this->check($cells)[0]);

            return DB::table('user_job_details')->where('user_id', $for->id)->first();
        };
        $row = $job($user('jobfull'), ['joining_date' => '15-08-2025', 'employment_type' => 'Contract']);
        $this->assertSame(['2025-08-15', 'contract', (int) $this->admin->tenant_id], [substr((string) $row->joining_date, 0, 10), $row->employment_type, (int) $row->tenant_id]);
        $this->assertNull($job($user('jobnone'), []), 'blank columns: no job details, as before');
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

    public function test_bank_columns_are_checked(): void
    {
        [, $problems] = $this->check(['bank_name' => 'SB', 'ifsc' => 'SBI1', 'branch_name' => 'X', 'uan_no' => '12', 'esic_no' => '123',
            'account_number' => str_repeat('1', 21), 'pf_no' => str_repeat('P', 21)]);
        $text = implode(' | ', $problems);
        foreach (['Bank Name', 'Account Number', 'IFSC', 'Branch Name', 'UAN No', 'PF No', 'ESIC No'] as $label) {
            $this->assertStringContainsString($label, $text);
        }
        $this->assertCount(7, $problems);

        // Excel number "<n>.0" → "<n>"; IFSC upper-cased (a number no employee has)
        $n = (string) random_int(10000000000, 99999999999);
        [$out, $problems] = $this->check(['account_number' => $n.'.0', 'ifsc' => 'hdfc0000123']);
        $this->assertSame([], $problems);
        $this->assertSame([$n, 'HDFC0000123'], [$out['account_number'], $out['ifsc']]);
    }

    public function test_account_number_of_another_employee_or_repeated_is_refused(): void
    {
        $holder = $this->employeeWithAadhaar((string) random_int(100000000000, 999999999999));
        $account = (string) random_int(10000000000, 99999999999);
        DB::table('user_bank_details')->insert(['user_id' => $holder->id, 'tenant_id' => $this->admin->tenant_id,
            'account_number' => $account, 'created_at' => now(), 'updated_at' => now()]);

        [, $problems] = $this->check(['account_number' => $account]);
        $this->assertSame(["Account Number is already used by Aadhaar Holder ({$holder->employee_id})."], $problems);

        $fresh = (string) random_int(10000000000, 99999999999);
        $rows = [
            ['Name', 'Email', 'Mobile No', 'Password', 'A/c No'],
            ['Bank One', "b1.{$this->tag}@phpunit.test", $this->mobile(), 'secret1', $fresh],
            ['Bank Two', "b2.{$this->tag}@phpunit.test", $this->mobile(), 'secret1', $fresh],
        ];
        $errors = $this->actingAs($this->admin)->postJson(route('employee.import'), ['file' => $this->csv($rows)])->assertStatus(422)->json('errors');
        $this->assertSame([['row' => 3, 'messages' => ['Account Number is repeated in row 2.']]], $errors);
    }

    public function test_template_has_bank_columns_and_text_cells_for_numbers(): void
    {
        $path = app(\App\Services\User\EmployeeImportTemplate::class)->build((int) $this->admin->tenant_id);
        try {
            $zip = new \ZipArchive();
            $zip->open($path);
            $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
            $styles = (string) $zip->getFromName('xl/styles.xml');
            $zip->close();
            $header = (new \App\Support\Spreadsheet\SpreadsheetReader())->readXlsx($path)[0];
        } finally {
            @unlink($path);
        }
        $this->assertSame(['Bank Name', 'Account Number', 'IFSC', 'Branch Name', 'UAN No', 'PF No', 'ESIC No'], array_slice($header, -7));
        $this->assertStringContainsString('<xf numFmtId="49"', $styles);
        $col = fn (string $h) => array_search($h, $header, true) + 1; // <col min/max> are 1-based
        foreach (['Mobile No', 'Aadhaar No', 'Account Number', 'Date of Birth', 'Date of Joining', 'Pin Code'] as $h) {
            $this->assertStringContainsString('<col min="'.$col($h).'" max="'.$col($h).'" width="24" style="2"', $sheet, $h);
        }
        $this->assertStringContainsString('<col min="'.$col('Name').'" max="'.$col('Name').'" width="24" customWidth', $sheet);
    }

    public function test_add_employee_wizard_now_saves_uan_and_pf(): void
    {
        $session = ['tenant_id' => $this->admin->tenant_id];
        $step1 = $this->actingAs($this->admin)->withSession($session)->postJson(route('employee.save.step'), [
            'step' => 1, 'name' => 'Wizard Bank', 'email' => "wizard.{$this->tag}@example.test", 'contact' => $this->mobile(),
            'password' => 'secret12', 'password_confirmation' => 'secret12', 'role' => 'employee',
        ])->assertOk()->json();

        $this->actingAs($this->admin)->withSession($session + ['employee_id' => $step1['employee_id']])->postJson(route('employee.save.step'), [
            'step' => 5, 'employee_id' => $step1['employee_id'], 'bank_name' => 'State Bank', 'account_number' => '1234567890',
            'ifsc' => 'SBIN0001234', 'branch_name' => 'Main', 'uan_no' => '100200300400', 'pf_no' => 'DLCPM0012345', 'esic_no' => '3100123456',
        ])->assertOk();

        $bank = DB::table('user_bank_details')->where('user_id', $step1['user_id'])->first();
        $this->assertSame(['100200300400', 'DLCPM0012345', '3100123456'], [$bank->uan_no, $bank->pf_no, $bank->esi_no]);
    }
}
