<?php

namespace App\Http\Controllers\Api\Asset;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\AcceptAssetRequest;
use App\Http\Requests\Api\ReturnAssetRequest;
use App\Services\Asset\AssetLifecycleService;
use App\Services\Asset\MyAssetService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Mobile "My Assets" (added 2026-12-03) — the employee's own assets, same set as
 * the web My Assets page. Logic in App\Services\Asset\MyAssetService; accepting
 * goes through AssetLifecycleService::accept() like the web Accept button.
 */
class MyAssetController extends Controller
{
    public function __construct(private MyAssetService $myAssets) {}

    /** GET /api/my-assets?filter=current|pending|past&status=&search=&per_page= */
    public function index(Request $request): JsonResponse
    {
        try {
            $me = Auth::user();
            $page = $this->myAssets->paginate($me, $request->only(['filter', 'status', 'search', 'per_page']));

            return response()->json([
                'success' => true,
                'message' => $page->total() > 0 ? 'Assets fetched successfully.' : 'No assets found.',
                'data' => $page->items(),
                'summary' => $this->myAssets->summary($me),
                'pagination' => [
                    'current_page' => $page->currentPage(),
                    'last_page' => $page->lastPage(),
                    'per_page' => $page->perPage(),
                    'total' => $page->total(),
                ],
            ]);
        } catch (Exception $e) {
            Log::error('My assets API error: '.$e->getMessage());
            report($e);

            return response()->json(['success' => false, 'message' => 'Unable to fetch your assets. Please try again later.'], 500);
        }
    }

    /** GET /api/my-assets/{id} — asset id (plain integer). */
    public function show(int $id): JsonResponse
    {
        try {
            $data = $this->myAssets->show(Auth::user(), $id);
            if ($data === null) {
                return response()->json(['success' => false, 'message' => 'Asset not found or not associated with your account.'], 404);
            }

            return response()->json(['success' => true, 'message' => 'Asset fetched successfully.', 'data' => $data]);
        } catch (Exception $e) {
            Log::error('My asset show API error: '.$e->getMessage());
            report($e);

            return response()->json(['success' => false, 'message' => 'Unable to fetch the asset. Please try again later.'], 500);
        }
    }

    /** POST /api/my-assets/assignments/{id}/accept — assignment id (my_assignment.id). */
    public function accept(AcceptAssetRequest $request, int $id, AssetLifecycleService $lifecycle): JsonResponse
    {
        $me = Auth::user();
        $assignment = $this->myAssets->myAssignment($me, $id);
        if (! $assignment) {
            return response()->json(['success' => false, 'message' => 'Assignment not found or not assigned to you.'], 404);
        }
        if ($assignment->status !== 'pending_acceptance') {
            return response()->json(['success' => false, 'message' => 'This asset is not waiting for your acceptance.'], 422);
        }

        try {
            $lifecycle->accept($assignment, $me, $request->input('note'));

            return response()->json([
                'success' => true,
                'message' => 'Asset accepted.',
                'data' => $this->myAssets->show($me, (int) $assignment->asset_id),
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (Exception $e) {
            Log::error('My asset accept API error: '.$e->getMessage());
            report($e);

            return response()->json(['success' => false, 'message' => 'Failed to accept the asset. Please try again later.'], 500);
        }
    }

    /** POST /api/my-assets/assignments/{id}/return — assignment id; only when my_assignment.can_return. */
    public function returnAsset(ReturnAssetRequest $request, int $id, AssetLifecycleService $lifecycle): JsonResponse
    {
        $me = Auth::user();
        $assignment = $this->myAssets->myAssignment($me, $id);
        if (! $assignment) {
            return response()->json(['success' => false, 'message' => 'Assignment not found or not assigned to you.'], 404);
        }
        // same rule as the web My Assets "Return" button: accepted and the asset is with me
        if ($assignment->status !== 'accepted' || (int) $assignment->asset?->current_assignee_id !== (int) $me->id) {
            return response()->json(['success' => false, 'message' => 'This asset is not currently with you, so it cannot be returned.'], 422);
        }

        try {
            $lifecycle->returnAsset($assignment, $me, $request->only(['return_condition', 'remarks']));

            return response()->json([
                'success' => true,
                'message' => 'Asset returned.',
                'data' => $this->myAssets->show($me, (int) $assignment->asset_id),
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (Exception $e) {
            Log::error('My asset return API error: '.$e->getMessage());
            report($e);

            return response()->json(['success' => false, 'message' => 'Failed to return the asset. Please try again later.'], 500);
        }
    }
}
