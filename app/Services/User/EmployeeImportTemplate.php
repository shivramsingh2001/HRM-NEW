<?php

namespace App\Services\User;

use App\Support\Spreadsheet\SpreadsheetWriter;

/**
 * Sample .xlsx for "Import Employees": an "Employees" sheet (one row per employee,
 * dropdowns for the fixed choices), a "How to fill" sheet and a hidden "Lists"
 * sheet with the options. The dropdowns show names; the import maps a name
 * (or a typed id/code) back to the id/code the wizard stores.
 * State follows the chosen country and City follows the chosen state. Number-like columns
 * (mobile, Aadhaar, account number, date of birth …) are Text cells, so Excel keeps them as typed.
 */
class EmployeeImportTemplate
{
    /** Template columns, in order: field => header. The import matches these headers. */
    public const COLUMNS = [
        'employee_id' => 'Employee ID',
        'name' => 'Name',
        'email' => 'Email',
        'contact' => 'Mobile No',
        'password' => 'Password',
        'role' => 'Role',
        'joining_date' => 'Date of Joining',
        'employment_type' => 'Employment Type',
        'personal_email' => 'Personal Email',
        'alternate_phone' => 'Alternate Phone',
        'gender' => 'Gender',
        'dob' => 'Date of Birth',
        'blood_group' => 'Blood Group',
        'marital_status' => 'Marital Status',
        'father_name' => "Father's Name",
        'mother_name' => "Mother's Name",
        'aadhaar_no' => 'Aadhaar No',
        'pan_no' => 'PAN No',
        'passport_number' => 'Passport No',
        'language_1' => 'Language 1',
        'language_2' => 'Language 2',
        'nationality' => 'Nationality',
        'about' => 'About',
        'country' => 'Country',
        'state' => 'State',
        'city' => 'City',
        'pin_code' => 'Pin Code',
        'permanent_address' => 'Permanent Address',
        'current_address' => 'Current Address',
        'bank_name' => 'Bank Name',
        'account_number' => 'Account Number',
        'ifsc' => 'IFSC',
        'branch_name' => 'Branch Name',
        'uan_no' => 'UAN No',
        'pf_no' => 'PF No',
        'esic_no' => 'ESIC No',
    ];

    /** Extra column after Role when the company has the Group Companies feature. */
    private const COMPANY = ['company' => 'Company'];

    /** Columns kept as Text: long numbers lose digits and dates get re-read by locale otherwise. */
    private const TEXT = ['employee_id', 'contact', 'alternate_phone', 'joining_date', 'dob', 'aadhaar_no', 'pin_code',
        'account_number', 'uan_no', 'pf_no', 'esic_no'];

    /** Dropdown rows: the data rows the import accepts (header = row 1). */
    private const LAST_ROW = EmployeeImportService::MAX_ROWS + 1;

    public function __construct(
        private EmployeeImportOptions $options = new EmployeeImportOptions(),
        private SpreadsheetWriter $writer = new SpreadsheetWriter(),
    ) {
    }

    /** @return array<string, string> COLUMNS, with Company when group companies are in use */
    public function columns(): array
    {
        $after = (int) array_search('role', array_keys(self::COLUMNS), true) + 1;

        return $this->options->companies()
            ? array_slice(self::COLUMNS, 0, $after) + self::COMPANY + self::COLUMNS
            : self::COLUMNS;
    }

    /** @return string path of a temporary .xlsx (caller deletes it) */
    public function build(int $tenantId): string
    {
        [$lists, $names] = $this->lists();

        return $this->writer->write([
            'Employees' => [array_values($this->columns()), $this->sampleRow($tenantId)],
            'How to fill' => $this->help($tenantId),
            'Lists' => $lists,
        ], [
            'hidden' => ['Lists'],
            'names' => $names,
            'dropdowns' => ['Employees' => $this->dropdowns()],
            'text' => ['Employees' => array_keys(array_intersect(array_keys($this->columns()), self::TEXT))],
        ]);
    }

    /**
     * Hidden "Lists" sheet + its named ranges. Columns: Languages | Countries, country code |
     * States, state code (all states, for the lookups) | one "States_<country>" column per country |
     * one "City_<state>" column per state.
     *
     * @return array{0:array<int,array<int,string|int>>, 1:array<string,string>}
     */
    private function lists(): array
    {
        $columns = [];   // header => values
        $columns['Languages'] = array_column($this->options->languages(), 'name');
        $columns['Countries'] = array_column($this->options->countries(), 'name');
        $columns['Country code'] = array_column($this->options->countries(), 'code');
        $columns['States'] = array_column($this->options->states(), 'name');
        $columns['State code'] = array_column($this->options->states(), 'code');
        foreach ($this->options->countries() as $c) {
            $columns['States_'.$c['code']] = array_column(array_filter($this->options->states(), fn ($s) => $s['country'] === $c['code']), 'name');
        }
        foreach ($this->options->states() as $s) {
            $columns['City_'.$s['code']] = array_column(array_filter($this->options->cities(), fn ($c) => $c['state'] === $s['code']), 'name');
        }

        if ($companies = array_keys($this->options->companies())) {
            $columns['Companies'] = $companies;
        }

        $headers = array_keys($columns);
        $height = max(1, ...array_values(array_map('count', $columns)));
        $rows = [$headers];
        for ($r = 0; $r < $height; $r++) {
            $rows[] = array_map(fn ($h) => $columns[$h][$r] ?? '', $headers);
        }

        $names = [];
        $col = array_flip($headers);
        $range = fn (string $h) => SpreadsheetWriter::listRange('Lists', $col[$h], 2, count($columns[$h]) + 1);
        $names['Languages'] = $range('Languages');
        $names['Countries'] = $range('Countries');
        if (isset($columns['Companies'])) {
            $names['Companies'] = $range('Companies');
        }
        $names['AllStates'] = $range('States');
        // two-column lookups: name → code
        $names['CountryKeys'] = $this->pair($col['Countries'], $col['Country code'], count($columns['Countries']) + 1);
        $names['StateKeys'] = $this->pair($col['States'], $col['State code'], count($columns['States']) + 1);
        foreach ($headers as $h) {
            if (str_starts_with($h, 'States_') || str_starts_with($h, 'City_')) {
                $names[$h] = $range($h);
            }
        }

        return [$rows, $names];
    }

    /** 'Lists'!$B$2:$C$n */
    private function pair(int $from, int $to, int $lastRow): string
    {
        return "'Lists'!\$".SpreadsheetWriter::column($from).'$2:$'.SpreadsheetWriter::column($to).'$'.max(2, $lastRow);
    }

    /** @return array<int,array{range:string, source:string|string[], error?:string}> */
    private function dropdowns(): array
    {
        $fields = array_keys($this->columns());
        $at = fn (string $field) => SpreadsheetWriter::column(array_search($field, $fields, true));
        $range = fn (string $field) => $at($field).'2:'.$at($field).self::LAST_ROW;

        return [
            ['range' => $range('role'), 'source' => array_keys(EmployeeImportOptions::ROLES), 'error' => 'Pick Employee, Manager or HR (blank = Employee).'],
            ...($this->options->companies() ? [['range' => $range('company'), 'source' => 'Companies', 'error' => 'Pick a company from the list (blank = main company).']] : []),
            ['range' => $range('employment_type'), 'source' => array_keys(EmployeeImportOptions::EMPLOYMENT_TYPES), 'error' => 'Pick Full-Time, Part-Time or Contract.'],
            ['range' => $range('gender'), 'source' => array_keys(EmployeeImportOptions::GENDERS)],
            ['range' => $range('blood_group'), 'source' => EmployeeImportOptions::BLOOD_GROUPS],
            ['range' => $range('marital_status'), 'source' => array_keys(EmployeeImportOptions::MARITAL)],
            ['range' => $range('language_1'), 'source' => 'Languages'],
            ['range' => $range('language_2'), 'source' => 'Languages'],
            ['range' => $range('country'), 'source' => 'Countries'],
            // blank country → all states; else that country's states
            ['range' => $range('state'), 'source' => 'IF('.$at('country').'2="",AllStates,INDIRECT("States_"&VLOOKUP('.$at('country').'2,CountryKeys,2,FALSE)))',
                'error' => 'Pick a state of the chosen country.'],
            ['range' => $range('city'), 'source' => 'INDIRECT("City_"&VLOOKUP('.$at('state').'2,StateKeys,2,FALSE))',
                'error' => 'Pick the state first, then a city of that state.'],
        ];
    }

    /** One example row using real options from the lists. @return array<int,string> */
    private function sampleRow(int $tenantId): array
    {
        $country = $this->options->countries()[0] ?? null;
        $state = $country ? collect($this->options->states())->firstWhere('country', $country['code']) : null;
        $city = $state ? collect($this->options->cities())->firstWhere('state', $state['code']) : null;

        $sample = [
            'employee_id' => EmployeeIdService::isManual($tenantId) ? 'EMP-101' : '',
            'name' => 'Rahul Sharma',
            'email' => 'rahul.sharma@example.com',
            'contact' => '9876543210',
            'password' => 'Pass@123',
            'role' => 'Employee',
            'company' => (string) array_key_first($this->options->companies()),
            'personal_email' => 'rahul.personal@example.com',
            'alternate_phone' => '',
            'gender' => 'Male',
            'dob' => '15-08-1995',
            'joining_date' => '01-04-2025',
            'employment_type' => 'Full-Time',
            'blood_group' => 'O+',
            'marital_status' => 'Single',
            'father_name' => 'Suresh Sharma',
            'mother_name' => 'Sunita Sharma',
            'aadhaar_no' => '',
            'pan_no' => '',
            'passport_number' => '',
            'language_1' => $this->options->languages()[0]['name'] ?? '',
            'language_2' => '',
            'nationality' => 'Indian',
            'about' => '',
            'country' => $country['name'] ?? '',
            'state' => $state['name'] ?? '',
            'city' => $city['name'] ?? '',
            'pin_code' => '',
            'permanent_address' => '',
            'current_address' => '',
            'bank_name' => '',
            'account_number' => '',
            'ifsc' => '',
            'branch_name' => '',
            'uan_no' => '',
            'pf_no' => '',
            'esic_no' => '',
        ];

        return array_map(fn ($field) => $sample[$field], array_keys($this->columns()));
    }

    /** "How to fill" sheet. @return array<int,array<int,string>> */
    private function help(int $tenantId): array
    {
        $idNote = EmployeeIdService::isManual($tenantId)
            ? 'Required: your company enters employee IDs manually. Letters, digits, - _ / (max 20).'
            : 'Optional: leave blank and an ID is created automatically.';

        return [
            ['Column', 'Required', 'What to enter'],
            ['Employee ID', EmployeeIdService::isManual($tenantId) ? 'Yes' : 'No', $idNote],
            ['Name', 'Yes', 'Full name.'],
            ['Email', 'Yes', 'Official email, not used by another employee.'],
            ['Mobile No', 'Yes', '10 digits, not used by another employee.'],
            ['Password', 'Yes', '6 to 10 characters (the employee logs in with it).'],
            ['Role', 'No', 'Pick from the list: Employee, Manager or HR. Blank = Employee.'],
            ...($this->options->companies() ? [['Company', 'No', 'Pick the company the employee works for from the list. Blank = '.array_key_first($this->options->companies()).'.']] : []),
            ['Date of Joining', 'No', 'DD-MM-YYYY, e.g. 01-04-2025 (an Excel date also works). A future date is allowed.'],
            ['Employment Type', 'No', 'Pick from the list: Full-Time, Part-Time or Contract.'],
            ['Gender / Blood Group / Marital Status', 'No', 'Pick from the list.'],
            ['Date of Birth', 'No', 'DD-MM-YYYY, e.g. 15-08-1995 (an Excel date also works).'],
            ['Alternate Phone', 'No', '10 digits.'],
            ['Aadhaar No / PAN No', 'No', 'Aadhaar 12 digits, PAN 10 characters; not used by another employee.'],
            ['Language 1 / Language 2', 'No', 'Pick from the list.'],
            ['Country / State / City', 'No', 'Pick the country, then the state, then the city (the lists follow your choice).'],
            ['Pin Code', 'No', '6 digits.'],
            ['Bank Name / Branch Name', 'No', '3 to 255 characters.'],
            ['Account Number', 'No', 'Up to 20 characters, not used by another employee.'],
            ['IFSC', 'No', '6 to 11 characters, e.g. SBIN0001234.'],
            ['UAN No / PF No / ESIC No', 'No', 'UAN 3-20, PF up to 20, ESIC 6-20 characters.'],
            ['', '', ''],
            ['Notes', '', 'One row per employee, at most '.EmployeeImportService::MAX_ROWS.' rows. Delete the sample row before uploading.'],
            ['', '', 'Nothing is imported if any row has a problem; the problems are listed by row number.'],
        ];
    }
}
