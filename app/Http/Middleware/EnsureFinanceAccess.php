<?php

namespace App\Http\Middleware;

use App\Services\Finance\FinanceAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Finance route gate — `finance:manage_team`. Abilities and rules: App\Services\Finance\FinanceAccess. */
class EnsureFinanceAccess
{
    public function __construct(private FinanceAccess $access)
    {
    }

    public function handle(Request $request, Closure $next, string $ability = 'access'): Response
    {
        if (! $this->access->can($request->user(), $ability)) {
            if ($request->expectsJson()) {
                abort(403, 'You do not have finance access for this action.');
            }

            return redirect()->route('dashboard')->withErrors(['error' => 'You do not have finance access for that.']);
        }

        return $next($request);
    }
}
