<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * An announcement needs an image (announcements.image is NOT NULL). The web Add form marks it
 * required, and the mobile API now refuses a missing image with the legacy envelope
 * (HTTP 200, success=false) instead of failing in the database with an HTTP 500.
 */
class AnnouncementImageRequiredTest extends TestCase
{
    use DatabaseTransactions;

    private int $tenantId;
    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();

        $features = app(\App\Services\FeatureService::class);
        $hr = User::withoutGlobalScopes()->whereIn('role', ['admin', 'hr'])->where('status', '1')->whereNotNull('tenant_id')
            ->orderBy('id')->get()->first(fn (User $u) => $features->enabled((int) $u->tenant_id, 'announcements'));
        if (! $hr) {
            $this->markTestSkipped('no HR / admin user with the announcements feature in the dev DB');
        }
        $this->hr = $hr;
        $this->tenantId = (int) $hr->tenant_id;
        app()->instance('current_tenant', Tenant::find($this->tenantId));
    }

    private function apiHeaders(User $user): array
    {
        $headers = ['Authorization' => 'Bearer '.auth('api')->login($user), 'Accept' => 'application/json'];
        if ($user->last_login_token !== null) {
            $headers['Device-Token'] = $user->last_login_token;
        }

        return $headers;
    }

    public function test_the_api_refuses_an_announcement_without_an_image(): void
    {
        $before = DB::table('announcements')->count();

        $this->withHeaders($this->apiHeaders($this->hr))
            ->post('/api/create-announcement', ['title' => 'phpunit-announcement', 'description' => 'x'])
            ->assertStatus(200)
            ->assertJson(['success' => false, 'message' => 'Please select an image']);

        $this->assertSame($before, DB::table('announcements')->count());
    }

    public function test_the_web_add_form_marks_the_image_required(): void
    {
        $html = $this->actingAs($this->hr)->withSession(['tenant_id' => $this->tenantId])
            ->get(route('announcement.index'))->assertOk()->getContent();

        $this->assertStringContainsString('for="image">Image * (Max: 2MB)</label>', $html);
        $this->assertMatchesRegularExpression('/<input type="file" class="form-control" name="image" required\s+id="image" accept=".jpg,.jpeg,.png,.gif">/', $html);
        $this->assertStringContainsString('id="addAnnouncementForm" enctype="multipart/form-data" novalidate>', $html);
        $this->assertStringContainsString("if (!file) return 'Please select an image';", $html);
    }
}
