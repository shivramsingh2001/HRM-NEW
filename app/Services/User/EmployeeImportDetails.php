<?php

namespace App\Services\User;

use App\Models\User;
use App\Models\UserBankDetail;
use App\Models\UserBasicDetail;
use App\Models\UserJobDetail;
use App\Models\UserLocation;
use App\Services\Company\EmployeeCompany;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Checks the non-login columns of one "Import Employees" row (role, wizard step 2
 * personal details, step 4 address, step 5 bank details) and turns what was typed or picked into the
 * values the Add Employee wizard stores:
 *  - a name or an id/code is accepted (case, spaces and "&"/"and" ignored); the id/code is kept,
 *    messages always name the option;
 *  - State must belong to Country and City to State; a blank Country / State is filled
 *    in from the state / city when that is unambiguous (a city name used in two states needs State).
 * Same format rules as the wizard; personal email must be new (as in the wizard),
 * Aadhaar / PAN / account number must not belong to another employee of the company.
 * save() then writes user_basic_details + user_locations + user_bank_details for the new employee,
 * and user_job_details when a joining date, employment type or a group company other than the main one was given.
 */
class EmployeeImportDetails
{
    /** Header aliases (lower-cased, letters/digits only) → field. */
    public const HEADERS = [
        'role' => 'role', 'userrole' => 'role',
        'company' => 'company', 'companyname' => 'company', 'groupcompany' => 'company', // read only with the Group Companies feature
        'dateofjoining' => 'joining_date', 'joiningdate' => 'joining_date', 'doj' => 'joining_date', 'dateofjoiningddmmyyyy' => 'joining_date',
        'employmenttype' => 'employment_type', 'employeetype' => 'employment_type',
        'personalemail' => 'personal_email', 'personalemailid' => 'personal_email', 'personalmail' => 'personal_email',
        'alternatephone' => 'alternate_phone', 'alternatemobile' => 'alternate_phone', 'alternatenumber' => 'alternate_phone',
        'alternatemobileno' => 'alternate_phone', 'alternatephoneno' => 'alternate_phone', 'altphone' => 'alternate_phone', 'altmobile' => 'alternate_phone',
        'gender' => 'gender', 'sex' => 'gender',
        'dateofbirth' => 'dob', 'dob' => 'dob', 'birthdate' => 'dob', 'dateofbirthddmmyyyy' => 'dob',
        'bloodgroup' => 'blood_group', 'blood' => 'blood_group',
        'maritalstatus' => 'marital_status', 'marital' => 'marital_status',
        'fathersname' => 'father_name', 'fathername' => 'father_name',
        'mothersname' => 'mother_name', 'mothername' => 'mother_name',
        'aadhaarno' => 'aadhaar_no', 'aadhaar' => 'aadhaar_no', 'aadhaarnumber' => 'aadhaar_no',
        'aadharno' => 'aadhaar_no', 'aadhar' => 'aadhaar_no', 'aadharnumber' => 'aadhaar_no',
        'panno' => 'pan_no', 'pan' => 'pan_no', 'pannumber' => 'pan_no', 'pancard' => 'pan_no',
        'passportno' => 'passport_number', 'passport' => 'passport_number', 'passportnumber' => 'passport_number',
        'language1' => 'language_1', 'language' => 'language_1', 'languages' => 'language_1',
        'language2' => 'language_2',
        'nationality' => 'nationality',
        'about' => 'about',
        'country' => 'country',
        'state' => 'state',
        'city' => 'city', 'district' => 'city',
        'pincode' => 'pin_code', 'pin' => 'pin_code', 'postalcode' => 'pin_code', 'zipcode' => 'pin_code', 'zip' => 'pin_code',
        'permanentaddress' => 'permanent_address',
        'currentaddress' => 'current_address', 'address' => 'current_address', 'presentaddress' => 'current_address',
        'bankname' => 'bank_name', 'bank' => 'bank_name',
        'accountnumber' => 'account_number', 'accountno' => 'account_number', 'bankaccountnumber' => 'account_number',
        'bankaccountno' => 'account_number', 'acno' => 'account_number', 'accno' => 'account_number',
        'ifsc' => 'ifsc', 'ifsccode' => 'ifsc',
        'branchname' => 'branch_name', 'bankbranch' => 'branch_name', 'bankbranchname' => 'branch_name', // not plain "Branch" (office branch)
        'uanno' => 'uan_no', 'uan' => 'uan_no', 'uannumber' => 'uan_no',
        'pfno' => 'pf_no', 'pf' => 'pf_no', 'pfnumber' => 'pf_no',
        'esicno' => 'esic_no', 'esic' => 'esic_no', 'esino' => 'esic_no', 'esicnumber' => 'esic_no',
    ];

    public const FIELDS = [
        'role', 'company', 'joining_date', 'employment_type', 'personal_email', 'alternate_phone', 'gender', 'dob', 'blood_group', 'marital_status',
        'father_name', 'mother_name', 'aadhaar_no', 'pan_no', 'passport_number', 'language_1', 'language_2',
        'nationality', 'about', 'country', 'state', 'city', 'pin_code', 'permanent_address', 'current_address',
        'bank_name', 'account_number', 'ifsc', 'branch_name', 'uan_no', 'pf_no', 'esic_no',
    ];

    public function __construct(private EmployeeImportOptions $options = new EmployeeImportOptions())
    {
    }

    /**
     * @param array<string,string> $row trimmed cells (FIELDS present, '' when blank)
     * @return array{0:array<string,mixed>, 1:array<int,string>} [values to store, problems]
     */
    public function check(array $row, int $tenantId): array
    {
        $messages = [];
        $row['pan_no'] = strtoupper($row['pan_no']);
        $row['ifsc'] = strtoupper($row['ifsc']);
        foreach (['alternate_phone', 'aadhaar_no', 'pin_code', 'account_number', 'uan_no', 'pf_no', 'esic_no'] as $f) {
            if (preg_match('/^\d+\.0+$/', $row[$f])) { // Excel number "110001.0"
                $row[$f] = strstr($row[$f], '.', true);
            }
        }

        $v = Validator::make($row, [
            'personal_email' => 'nullable|email|max:255',
            'alternate_phone' => 'nullable|digits:10',
            'father_name' => 'nullable|min:3|max:255',
            'mother_name' => 'nullable|min:3|max:255',
            'aadhaar_no' => 'nullable|digits:12',
            'pan_no' => 'nullable|alpha_num|size:10',
            'passport_number' => 'nullable|max:20',
            'nationality' => 'nullable|max:255',
            'about' => 'nullable|min:5|max:255',
            'pin_code' => 'nullable|digits:6',
            'permanent_address' => 'nullable|max:1000',
            'current_address' => 'nullable|max:255',
            // wizard step 5 (bank details)
            'bank_name' => 'nullable|min:3|max:255',
            'account_number' => 'nullable|max:20',
            'ifsc' => 'nullable|min:6|max:11',
            'branch_name' => 'nullable|min:3|max:255',
            'uan_no' => 'nullable|min:3|max:20',
            'pf_no' => 'nullable|max:20',
            'esic_no' => 'nullable|min:6|max:20',
        ], [], array_intersect_key(EmployeeImportTemplate::COLUMNS, array_flip(self::FIELDS)));
        $bad = $v->errors();
        array_push($messages, ...$bad->all());

        $out = array_map(fn ($value) => $value === '' ? null : $value, array_intersect_key($row, array_flip(self::FIELDS)));

        $out['role'] = $this->pick($row['role'], EmployeeImportOptions::ROLES) ?? 'employee';
        if ($out['role'] === false) {
            $messages[] = 'Role must be Employee, Manager or HR (blank = Employee).';
        }
        $companies = $this->options->companies();
        $out['company'] = $companies ? $this->pick($row['company'], $companies) : null;
        if ($out['company'] === false) {
            $messages[] = 'Company must be one of: '.implode(', ', array_keys($companies)).' (blank = '.array_key_first($companies).').';
        }
        $out['joining_date'] = $this->anyDate($row['joining_date']);
        if ($out['joining_date'] === false || ($out['joining_date'] !== null && $out['joining_date'] <= '1950-01-01')) {
            $messages[] = 'Date of Joining must be a date written as DD-MM-YYYY (e.g. 15-08-2025).';
        }
        $out['employment_type'] = $this->pick($row['employment_type'], EmployeeImportOptions::EMPLOYMENT_TYPES);
        if ($out['employment_type'] === false) {
            $messages[] = 'Employment Type must be Full-Time, Part-Time or Contract.';
        }
        $out['gender'] = $this->pick($row['gender'], EmployeeImportOptions::GENDERS);
        if ($out['gender'] === false) {
            $messages[] = 'Gender must be Male, Female or Other.';
        }
        $out['marital_status'] = $this->pick($row['marital_status'], EmployeeImportOptions::MARITAL);
        if ($out['marital_status'] === false) {
            $messages[] = 'Marital Status must be Single, Married, Widow or Divorced.';
        }
        $out['blood_group'] = $this->bloodGroup($row['blood_group']);
        if ($out['blood_group'] === false) {
            $messages[] = 'Blood Group must be one of '.implode(', ', EmployeeImportOptions::BLOOD_GROUPS).'.';
        }
        $out['dob'] = $this->date($row['dob']);
        if ($out['dob'] === false) {
            $messages[] = 'Date of Birth must be a past date written as DD-MM-YYYY (e.g. 15-08-1995).';
        }
        [$out['language'], $languageProblems] = $this->languages([$row['language_1'], $row['language_2']]);
        unset($out['language_1'], $out['language_2']);
        array_push($messages, ...$languageProblems);
        $out['nationality'] ??= 'Indian';

        [$out['country'], $out['state'], $out['city'], $placeProblems] = $this->place($row['country'], $row['state'], $row['city']);
        array_push($messages, ...$placeProblems);

        foreach ($this->taken($out, $tenantId, $bad->keys()) as $problem) {
            $messages[] = $problem;
        }

        return [$out, $messages];
    }

    /**
     * Saves a checked row's personal details and address for a new employee, the same
     * columns wizard steps 2, 4 and 5 write (the rows are always created, as the wizard does).
     *
     * @param array<string,mixed> $values from check()
     */
    public function save(User $user, array $values): void
    {
        $tenant = ['user_id' => $user->id, 'tenant_id' => $user->tenant_id];

        (new UserBasicDetail())->forceFill($tenant + [
            'personal_email' => $values['personal_email'],
            'alternate_phone' => $values['alternate_phone'],
            'gender' => $values['gender'],
            'dob' => $values['dob'],
            'blood_group' => $values['blood_group'],
            'marital_status' => $values['marital_status'],
            'father_name' => $values['father_name'],
            'mother_name' => $values['mother_name'],
            'nationality' => $values['nationality'],
            'about' => $values['about'],
            'aadhaar_no' => $values['aadhaar_no'],
            'pan_no' => $values['pan_no'],
            'passport_number' => $values['passport_number'],
            'language' => json_encode($values['language']),
        ])->save();

        (new UserLocation())->forceFill($tenant + [
            'country' => $values['country'],
            'state' => $values['state'],
            'city' => $values['city'],
            'permanent_address' => $values['permanent_address'],
            'address' => $values['current_address'],
            'pincode' => $values['pin_code'],
        ])->save();

        (new UserBankDetail())->forceFill($tenant + [
            'bank_name' => $values['bank_name'],
            'account_number' => $values['account_number'],
            'ifsc' => $values['ifsc'],
            'branch_name' => $values['branch_name'],
            'uan_no' => $values['uan_no'],
            'pf_no' => $values['pf_no'],
            'esi_no' => $values['esic_no'], // the wizard's column name
        ])->save();

        // Job details only when the row has some; none = the main company, so that one needs no row.
        // Company left empty: the first one this user works with (the main one, unless an HR user has no access to it).
        $company = (int) ($values['company'] ?? array_values($this->options->companies())[0] ?? 0);
        $company = $company && $company !== app(EmployeeCompany::class)->mainId() ? $company : null;
        $job = array_filter(['joining_date' => $values['joining_date'], 'employment_type' => $values['employment_type'], 'company_id' => $company]);
        if ($job) {
            (new UserJobDetail())->forceFill($tenant + $job)->save();
        }
    }

    /** Comparable form of a name: lower-case, "&" = "and", letters and digits only. */
    public static function key(string $value): string
    {
        return preg_replace('/[^a-z0-9]+/', '', str_replace('&', 'and', strtolower($value)));
    }

    /**
     * Label or stored value of a fixed list → stored value; null = blank, false = not in the list.
     *
     * @param array<string,string> $map label => value
     */
    private function pick(string $value, array $map): string|false|null
    {
        if ($value === '') {
            return null;
        }
        foreach ($map as $label => $stored) {
            if (in_array(self::key($value), [self::key($label), self::key($stored)], true)) {
                return $stored;
            }
        }

        return false;
    }

    /** "o+", "O +ve", "O positive" → "O+"; null = blank, false = unknown. */
    private function bloodGroup(string $value): string|false|null
    {
        if ($value === '') {
            return null;
        }
        $v = strtoupper(preg_replace('/\s+/', '', $value));
        $v = preg_replace(['/(\+VE|POSITIVE|POS)$/', '/(-VE|NEGATIVE|NEG)$/'], ['+', '-'], $v);

        return in_array($v, EmployeeImportOptions::BLOOD_GROUPS, true) ? $v : false;
    }

    /** A past date (date of birth): as anyDate(), and false for today or later. */
    public function date(string $value): string|false|null
    {
        $date = $this->anyDate($value);

        return is_string($date) && $date >= Carbon::today()->toDateString() ? false : $date;
    }

    /** DD-MM-YYYY, DD/MM/YYYY, DD.MM.YYYY, YYYY-MM-DD or an Excel date number → Y-m-d; null = blank, false = invalid. */
    public function anyDate(string $value): string|false|null
    {
        if ($value === '') {
            return null;
        }
        $date = null;
        if (preg_match('/^\d{1,5}(\.0+)?$/', $value)) {            // Excel stores a date cell as days since 1899-12-30
            $date = Carbon::create(1899, 12, 30)->addDays((int) $value);
        } else {
            // j / n also allow a single-digit day or month (5-8-1995); the round trip refuses 31-02-1995
            foreach (['d-m-Y', 'j-n-Y', 'd/m/Y', 'j/n/Y', 'd.m.Y', 'j.n.Y', 'Y-m-d', 'Y-n-j', 'Y/m/d'] as $format) {
                $try = \DateTime::createFromFormat('!'.$format, $value);
                if ($try !== false && $try->format($format) === $value) {
                    $date = Carbon::instance($try);
                    break;
                }
            }
        }

        return $date && $date->year >= 1900 ? $date->toDateString() : false;
    }

    /**
     * Language 1 / Language 2 (a cell may also hold "Hindi, English") → ids as strings, the
     * wizard's JSON format.
     *
     * @param array<int,string> $cells
     * @return array{0:array<int,string>, 1:array<int,string>}
     */
    private function languages(array $cells): array
    {
        $ids = [];
        $problems = [];
        foreach ($cells as $cell) {
            foreach (preg_split('/\s*[,;\/]\s*/', $cell, -1, PREG_SPLIT_NO_EMPTY) as $value) {
                $found = $this->find($this->options->languages(), $value, 'id');
                if ($found) {
                    $ids[(string) $found['id']] = (string) $found['id'];
                } else {
                    $problems[] = "Language {$value} was not found. Pick one from the list.";
                }
            }
        }

        return [array_values($ids), $problems];
    }

    /**
     * Country / State / City (names or codes) → codes, checked against each other.
     *
     * @return array{0:?int, 1:?int, 2:?int, 3:array<int,string>}
     */
    private function place(string $country, string $state, string $city): array
    {
        $c = $s = $t = null;
        if ($country !== '') {
            $c = $this->find($this->options->countries(), $country, 'code');
            if (! $c) {
                return [null, null, null, ["Country {$country} was not found."]];
            }
        }

        if ($state !== '') {
            $states = $c ? array_filter($this->options->states(), fn ($x) => $x['country'] === $c['code']) : $this->options->states();
            $matches = $this->findAll($states, $state, 'code');
            if (! $matches) {
                $elsewhere = $c ? $this->find($this->options->states(), $state, 'code') : null;

                return [$c['code'] ?? null, null, null, [$elsewhere
                    ? "State {$elsewhere['name']} is not in {$c['name']}."
                    : "State {$state} was not found."]];
            }
            if (count($matches) > 1) {
                return [null, null, null, ["State {$state} is in more than one country; fill the Country column."]];
            }
            $s = $matches[0];
            $c ??= $this->find($this->options->countries(), (string) $s['country'], 'code');
        }

        if ($city !== '') {
            $cities = $s ? array_filter($this->options->cities(), fn ($x) => $x['state'] === $s['code']) : $this->options->cities();
            if (! $s && $c) {
                $codes = array_column(array_filter($this->options->states(), fn ($x) => $x['country'] === $c['code']), 'code');
                $cities = array_filter($cities, fn ($x) => in_array($x['state'], $codes, true));
            }
            $matches = $this->findAll($cities, $city, 'code');
            if (! $matches) {
                $elsewhere = $s ? $this->find($this->options->cities(), $city, 'code') : null;
                $problem = $elsewhere
                    ? "City {$elsewhere['name']} is not in state {$s['name']}."
                    : ($s ? "City {$city} was not found in state {$s['name']}." : "City {$city} was not found.");

                return [$c['code'] ?? null, $s['code'] ?? null, null, [$problem]];
            }
            // the same name twice inside one state (a duplicate city row) → the first code
            if (count(array_unique(array_column($matches, 'state'))) > 1) {
                $in = array_map(fn ($m) => $this->stateName($m['state']), $matches);

                return [$c['code'] ?? null, null, null, ["City {$matches[0]['name']} is in more than one state (".implode(', ', $in).'); fill the State column.']];
            }
            $t = $matches[0];
            $s ??= $this->find($this->options->states(), (string) $t['state'], 'code');
            $c ??= $s ? $this->find($this->options->countries(), (string) $s['country'], 'code') : null;
        }

        return [$c['code'] ?? null, $s['code'] ?? null, $t['code'] ?? null, []];
    }

    private function stateName(int $code): string
    {
        return $this->find($this->options->states(), (string) $code, 'code')['name'] ?? (string) $code;
    }

    /**
     * @template T of array
     * @param array<int,T> $list
     * @return T|null the one option whose name or id/code matches (first if several)
     */
    private function find(array $list, string $value, string $codeKey): ?array
    {
        return $this->findAll($list, $value, $codeKey)[0] ?? null;
    }

    /**
     * Options matching by id/code (digits) or by name.
     *
     * @template T of array
     * @param array<int,T> $list
     * @return array<int,T>
     */
    private function findAll(array $list, string $value, string $codeKey): array
    {
        $value = trim($value);
        if (preg_match('/^\d+(\.0+)?$/', $value)) {
            $code = (int) $value;
            $hits = array_filter($list, fn ($o) => $o[$codeKey] === $code);
            if ($hits) {
                return array_values($hits);
            }
        }
        $key = self::key($value);

        $hits = $key === '' ? [] : array_values(array_filter($list, fn ($o) => self::key($o['name']) === $key));
        usort($hits, fn ($a, $b) => $a[$codeKey] <=> $b[$codeKey]); // lowest id/code first

        return $hits;
    }

    /**
     * Personal email already saved (any company, as in the wizard); Aadhaar / PAN / bank account
     * number of another employee of this company. Fields that already failed a format check are skipped.
     *
     * @param array<string,mixed> $out
     * @param array<int,string> $skip
     * @return array<int,string>
     */
    private function taken(array $out, int $tenantId, array $skip): array
    {
        $problems = [];
        if ($out['personal_email'] !== null && ! in_array('personal_email', $skip, true)
            && DB::table('user_basic_details')->whereNull('deleted_at')->where('personal_email', $out['personal_email'])->exists()) {
            $problems[] = 'Personal Email is already used by another employee.';
        }
        foreach (['aadhaar_no' => 'Aadhaar No', 'pan_no' => 'PAN No', 'account_number' => 'Account Number'] as $field => $label) {
            if ($out[$field] === null || in_array($field, $skip, true)) {
                continue;
            }
            $table = $field === 'account_number' ? 'user_bank_details' : 'user_basic_details';
            $holder = DB::table($table.' as b')->join('users as u', 'u.id', '=', 'b.user_id')
                ->where('b.tenant_id', $tenantId)->where('u.tenant_id', $tenantId)
                ->whereNull('b.deleted_at')
                ->where('b.'.$field, $out[$field])->first(['u.name', 'u.employee_id']);
            if ($holder) {
                $problems[] = "{$label} is already used by {$holder->name}".($holder->employee_id ? " ({$holder->employee_id})" : '').'.';
            }
        }

        return $problems;
    }
}
