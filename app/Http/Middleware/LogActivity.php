<?php

namespace App\Http\Middleware;

use App\Services\Audit\ActivityLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Audit log Phase 4 — activity log (views & exports). Does nothing during the
 * request; terminate() runs after the response has been sent and hands it to
 * ActivityLogger, which decides whether to write an activity_logs row (only when
 * the feature is on for the company). On both the web and api groups.
 */
class LogActivity
{
    public function __construct(private ActivityLogger $activity) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->activity->record($request, $response);
    }
}
