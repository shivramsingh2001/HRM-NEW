<?php

namespace App\Services\Audit;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Who / where / which batch for every audit_logs row (Audit log Phase 1).
 * Bound `scoped`, so each request, queued job or command run gets its own batch id.
 *
 *  - actor:  tenant_user (logged-in web or JWT user), super_admin_impersonating
 *            (session "impersonation": actor_id = super admin, impersonating_user_id =
 *            the tenant user being acted as — same shape ImpersonationController writes),
 *            or system (no user: cron, queue, console).
 *  - source: web | api | console | import (import set explicitly via usingSource()).
 */
class AuditContext
{
    private ?string $batchId = null;

    private ?string $source = null;

    private int $muted = 0;

    public function batchId(): string
    {
        return $this->batchId ??= (string) Str::uuid();
    }

    public function source(): string
    {
        if ($this->source !== null) {
            return $this->source;
        }
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return 'console';
        }

        return request()->is('api/*') ? 'api' : 'web';
    }

    /** Run $callback with a fixed source (e.g. 'import'), restoring the previous one after. */
    public function usingSource(string $source, callable $callback): mixed
    {
        $previous = $this->source;
        $this->source = $source;
        try {
            return $callback();
        } finally {
            $this->source = $previous;
        }
    }

    /** Run $callback without writing model-change audit rows (bulk system jobs, seeders). */
    public function withoutAuditing(callable $callback): mixed
    {
        $this->muted++;
        try {
            return $callback();
        } finally {
            $this->muted--;
        }
    }

    public function isMuted(): bool
    {
        return $this->muted > 0;
    }

    /**
     * Resolve the actor for a row. $actorType / $actorId are what the caller passed;
     * a tenant_user call made by the logged-in user during an impersonation session is
     * re-written to super_admin_impersonating so the real person is recorded.
     *
     * @return array{actor_type:string, actor_id:?int, impersonating_user_id:?int}
     */
    public function actor(?string $actorType = null, ?int $actorId = null): array
    {
        $userId = $this->currentUserId();

        if ($actorType === null) {
            $actorType = $userId ? 'tenant_user' : 'system';
            $actorId = $userId;
        }

        $imp = $this->impersonation();
        if ($imp && $actorType === 'tenant_user' && $actorId !== null && $actorId === $userId) {
            return ['actor_type' => 'super_admin_impersonating', 'actor_id' => (int) $imp['by'], 'impersonating_user_id' => $userId];
        }

        return ['actor_type' => $actorType, 'actor_id' => $actorId, 'impersonating_user_id' => null];
    }

    public function currentUserId(): ?int
    {
        try {
            $id = Auth::id();
            if ($id === null && request()->is('api/*')) {
                $id = Auth::guard('api')->id();
            }

            return $id !== null ? (int) $id : null;
        } catch (\Throwable) {
            return null; // bad / expired token: treat as no user, never break the save
        }
    }

    /** Tenant of the logged-in user (for models without their own tenant_id). */
    public function currentTenantId(): ?int
    {
        try {
            $user = Auth::user() ?? (request()->is('api/*') ? Auth::guard('api')->user() : null);

            return $user?->tenant_id !== null ? (int) $user->tenant_id : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array{by:int|string}|null */
    private function impersonation(): ?array
    {
        $request = request();
        if (! $request->hasSession()) {
            return null;
        }
        $imp = $request->session()->get('impersonation');

        return is_array($imp) && ! empty($imp['by']) ? $imp : null;
    }
}
