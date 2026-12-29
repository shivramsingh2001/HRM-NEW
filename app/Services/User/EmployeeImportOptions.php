<?php

namespace App\Services\User;

use App\Models\City;
use App\Models\Country;
use App\Models\Language;
use App\Models\State;
use App\Services\Company\EmployeeCompany;

/**
 * The choices the employee import accepts, shared by the template (dropdowns)
 * and the import (matching a typed name or id/code back to what is stored).
 * Fixed lists are label => stored value, the same values the Add Employee wizard saves.
 * Languages, countries, states and cities are shared lists (no company scope), active rows only.
 */
class EmployeeImportOptions
{
    public const ROLES = ['Employee' => 'employee', 'Manager' => 'manager', 'HR' => 'hr'];

    public const GENDERS = ['Male' => 'm', 'Female' => 'f', 'Other' => 'o'];

    public const MARITAL = ['Single' => 'single', 'Married' => 'married', 'Widow' => 'widow', 'Divorced' => 'divorced'];

    public const EMPLOYMENT_TYPES = ['Full-Time' => 'full-time', 'Part-Time' => 'part-time', 'Contract' => 'contract'];

    public const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    /** @var array{languages:array<int,array{id:int,name:string}>, countries:array<int,array{code:int,name:string}>, states:array<int,array{code:int,name:string,country:int}>, cities:array<int,array{code:int,name:string,state:int}>}|null */
    private ?array $lists = null;

    /** @var array<string,string>|null */
    private ?array $companies = null;

    /** @return array<string,string> name => id of the active group companies (main first); empty when the feature is off */
    public function companies(): array
    {
        return $this->companies ??= app(EmployeeCompany::class)->choices()->map(fn (string $name) => trim($name))->flip()->map(fn (int $id) => (string) $id)->all();
    }

    /** @return array<int,array{id:int,name:string}> */
    public function languages(): array
    {
        return $this->lists()['languages'];
    }

    /** @return array<int,array{code:int,name:string}> */
    public function countries(): array
    {
        return $this->lists()['countries'];
    }

    /** @return array<int,array{code:int,name:string,country:int}> */
    public function states(): array
    {
        return $this->lists()['states'];
    }

    /** @return array<int,array{code:int,name:string,state:int}> */
    public function cities(): array
    {
        return $this->lists()['cities'];
    }

    /** @return array{languages:array<int,array{id:int,name:string}>, countries:array<int,array{code:int,name:string}>, states:array<int,array{code:int,name:string,country:int}>, cities:array<int,array{code:int,name:string,state:int}>} */
    private function lists(): array
    {
        return $this->lists ??= [
            'languages' => Language::where('status', 1)->orderBy('name')->toBase()->get(['id', 'name'])
                ->map(fn ($l) => ['id' => (int) $l->id, 'name' => trim((string) $l->name)])->all(),
            'countries' => Country::where('status', 1)->orderBy('name')->toBase()->get(['country_code', 'name'])
                ->map(fn ($c) => ['code' => (int) $c->country_code, 'name' => trim((string) $c->name)])->all(),
            'states' => State::where('status', 1)->orderBy('name')->toBase()->get(['state_code', 'name', 'country_code'])
                ->map(fn ($s) => ['code' => (int) $s->state_code, 'name' => trim((string) $s->name), 'country' => (int) $s->country_code])->all(),
            'cities' => City::where('status', 1)->orderBy('name')->toBase()->get(['city_code', 'name', 'state_code'])
                ->map(fn ($c) => ['code' => (int) $c->city_code, 'name' => trim((string) $c->name), 'state' => (int) $c->state_code])->all(),
        ];
    }
}
