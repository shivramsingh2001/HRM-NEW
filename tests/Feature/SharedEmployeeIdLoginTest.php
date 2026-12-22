<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Auth\LoginAccountResolver;
use App\Services\LoginAttemptService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * One employee ID in two companies (IDs are unique per company since the manual
 * employee ID plan): web login and mobile /api/login pick the company whose password
 * matches (LoginAccountResolver). Shared dev DB — throwaway users, cleaned in tearDown.
 */
class SharedEmployeeIdLoginTest extends TestCase
{
    private const HOST = 'https://hrm.phpunit-example.com';

    /** @var array<int,User> one per company, same employee_id */
    private array $users = [];

    private string $sharedId;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => self::HOST,
            'tenancy.app_host' => 'hrm.phpunit-example.com',
            'tenancy.base_domain' => 'phpunit-example.com',
            'tenancy.redirect_company_subdomains' => true,
        ]);

        $indexes = collect(DB::select('SHOW INDEX FROM users'))->pluck('Key_name');
        if ($indexes->contains('users_employee_id_unique')) {
            $this->markTestSkipped('Employee IDs are still unique across companies here (migration 2026_12_16_000001 not run).');
        }

        // Two companies whose login gates pass (active, no expired subscription).
        $tenantIds = Tenant::where('status', 'active')->orderBy('id')->pluck('id')->filter(function ($id) {
            $sub = DB::table('tenant_subscriptions')->where('tenant_id', $id)->whereIn('status', ['active', 'trial'])
                ->orderByDesc('start_date')->orderByDesc('id')->first();
            $end = $sub?->end_date ?? ($sub?->status === 'trial' ? $sub?->trial_ends_at : null);

            return ! $end || now()->lt($end);
        })->take(2)->values();

        if ($tenantIds->count() < 2) {
            $this->markTestSkipped('Needs two active tenants in the dev DB.');
        }

        $this->sharedId = 'ZQSH-'.random_int(10000, 99999);
        foreach ($tenantIds as $i => $tenantId) {
            $this->users[] = User::withoutGlobalScopes()->forceCreate([
                'name' => 'Shared ID '.($i ? 'B' : 'A').' '.uniqid(),
                'email' => 'sharedid.'.uniqid().'@phpunit.test',
                'employee_id' => $this->sharedId,
                'password' => bcrypt('pass-company-'.($i ? 'b' : 'a')),
                'role' => 'employee',
                'status' => 1,
                'tenant_id' => $tenantId,
            ]);
        }
    }

    protected function tearDown(): void
    {
        $ids = array_map(fn (User $u) => $u->id, $this->users);
        if ($ids) {
            DB::table('audit_logs')->where(fn ($q) => $q->whereIn('subject_user_id', $ids)
                ->orWhere(fn ($q) => $q->where('entity_type', 'users')->whereIn('entity_id', $ids))
                ->orWhere(fn ($q) => $q->where('actor_type', 'tenant_user')->whereIn('actor_id', $ids)))->delete();
            User::withoutGlobalScopes()->whereIn('id', $ids)->forceDelete();
        }
        if (isset($this->sharedId)) {
            $attempts = app(LoginAttemptService::class);
            $attempts->clear($this->sharedId);
            $attempts->clear('web:'.strtolower($this->sharedId));
        }
        parent::tearDown();
    }

    private function forgetLogin(): void
    {
        auth()->logout();
        auth('api')->logout();
        app()->forgetInstance('current_tenant');
        $this->app['auth']->forgetGuards();
    }

    public function test_web_login_picks_the_company_whose_password_matches(): void
    {
        foreach ($this->users as $i => $user) {
            $this->post(self::HOST.'/login', ['employee_id' => $this->sharedId, 'password' => 'pass-company-'.($i ? 'b' : 'a')])
                ->assertRedirect()->assertSessionHasNoErrors();
            $this->assertAuthenticatedAs($user);
            $this->assertSame((int) $user->tenant_id, (int) session('tenant_id'));
            $this->forgetLogin();
        }
    }

    public function test_mobile_login_picks_the_company_whose_password_matches(): void
    {
        foreach ($this->users as $i => $user) {
            $res = $this->postJson(self::HOST.'/api/login', ['employee_id' => $this->sharedId, 'password' => 'pass-company-'.($i ? 'b' : 'a')])
                ->assertOk()->assertJson(['success' => true]);
            $this->assertNotEmpty($res->json('data.token'));
            $this->assertSame((int) $user->tenant_id, (int) app('current_tenant')->id);
            $this->forgetLogin();
        }
    }

    public function test_wrong_password_gets_the_normal_reply_and_reveals_nothing(): void
    {
        $this->post(self::HOST.'/login', ['employee_id' => $this->sharedId, 'password' => 'wrong-pass'])
            ->assertSessionHasErrors(['error' => 'Password not matched.']);
        $this->assertGuest();

        $this->postJson(self::HOST.'/api/login', ['employee_id' => $this->sharedId, 'password' => 'wrong-pass'])
            ->assertOk()->assertExactJson(['success' => false, 'message' => 'Invalid password.']);
    }

    public function test_same_password_in_both_companies_asks_for_email_or_mobile(): void
    {
        DB::table('users')->whereIn('id', array_map(fn ($u) => $u->id, $this->users))->update(['password' => bcrypt('same-pass')]);

        $this->post(self::HOST.'/login', ['employee_id' => $this->sharedId, 'password' => 'same-pass'])
            ->assertSessionHasErrors(['error' => LoginAccountResolver::AMBIGUOUS_MESSAGE]);
        $this->assertGuest();

        $this->postJson(self::HOST.'/api/login', ['employee_id' => $this->sharedId, 'password' => 'same-pass'])
            ->assertOk()->assertExactJson(['success' => false, 'message' => LoginAccountResolver::AMBIGUOUS_MESSAGE]);

        // email still logs each one in
        $this->post(self::HOST.'/login', ['employee_id' => $this->users[1]->email, 'password' => 'same-pass'])->assertRedirect();
        $this->assertAuthenticatedAs($this->users[1]);
    }

    public function test_an_id_used_once_works_as_before(): void
    {
        $this->users[1]->forceFill(['employee_id' => 'ZQSH-'.random_int(100000, 999999)])->save();

        $this->post(self::HOST.'/login', ['employee_id' => $this->sharedId, 'password' => 'pass-company-a'])->assertRedirect();
        $this->assertAuthenticatedAs($this->users[0]);
        $this->forgetLogin();

        $this->post(self::HOST.'/login', ['employee_id' => $this->sharedId, 'password' => 'pass-company-b'])
            ->assertSessionHasErrors(['error' => 'Password not matched.']);
    }

    public function test_resolver_rules(): void
    {
        $this->assertSame($this->users[1]->id, LoginAccountResolver::resolve('employee_id', strtolower($this->sharedId), 'pass-company-b')['user']?->id);
        $this->assertSame($this->users[0]->id, LoginAccountResolver::resolve('employee_id', $this->sharedId, 'nope')['user']?->id); // first account
        $this->assertSame($this->users[0]->id, LoginAccountResolver::resolve('employee_id', $this->sharedId, '')['user']?->id);
        $this->assertSame(['user' => null, 'ambiguous' => false], LoginAccountResolver::resolve('employee_id', 'NOPE'.uniqid(), 'x'));
    }
}
