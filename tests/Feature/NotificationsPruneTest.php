<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** notifications:prune deletes only old, read notifications. Shared dev DB, rolled back. */
class NotificationsPruneTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        DB::table('notifications')->delete(); // rolled back
        foreach (['old-read' => [100, 95], 'old-unread' => [100, null], 'old-read-lately' => [100, 5], 'new-read' => [20, 19], 'month-read' => [45, 44]] as $id => [$created, $read]) {
            DB::table('notifications')->insert(['id' => $id, 'type' => 'phpunit', 'notifiable_type' => 'phpunit', 'notifiable_id' => 1, 'data' => '{}',
                'read_at' => $read === null ? null : now()->subDays($read), 'created_at' => now()->subDays($created), 'updated_at' => now()->subDays($created)]);
        }
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function left(): array
    {
        return DB::table('notifications')->orderBy('id')->pluck('id')->all();
    }

    public function test_only_old_read_ones_go(): void
    {
        config(['notifications.retention_days' => 0]);
        $this->artisan('notifications:prune')->expectsOutputToContain('nothing deleted')->assertSuccessful();
        config(['notifications.retention_days' => 90]);
        $this->artisan('notifications:prune', ['--dry-run' => true])->expectsOutputToContain('1 read notification(s)')->assertSuccessful();
        $this->assertCount(5, $this->left());
        $this->artisan('notifications:prune')->expectsOutputToContain('Deleted 1 ')->assertSuccessful();
        $this->assertSame(['month-read', 'new-read', 'old-read-lately', 'old-unread'], $this->left());
    }

    public function test_never_less_than_a_month(): void
    {
        config(['notifications.retention_days' => 1]);
        $this->artisan('notifications:prune')->expectsOutputToContain('older than 30 days')->assertSuccessful();
        $this->assertSame(['new-read', 'old-read-lately', 'old-unread'], $this->left());
    }
}
