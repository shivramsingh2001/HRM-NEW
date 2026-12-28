<?php

namespace App\Http\Controllers\Holiday;

use App\Http\Controllers\Controller;
use App\Models\Holiday;
use Exception;
use Illuminate\Http\Request;

class HolidayController extends Controller
{
    /**
     * A holiday name is unique within the company and year (Diwali can come
     * back every year; another company can use the same names).
     */
    private function uniqueInYear(Request $request, ?int $ignoreId = null): \Closure
    {
        return function ($attribute, $value, $fail) use ($request, $ignoreId) {
            try {
                $year = \Carbon\Carbon::parse($request->input('start_date'))->year;
            } catch (\Throwable $e) {
                report($e);
                return; // start_date has its own rule
            }
            $exists = \Illuminate\Support\Facades\DB::table('holidays')
                ->where('tenant_id', auth()->user()->tenant_id)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim((string) $value))])
                ->whereYear('start_date', $year)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists();
            if ($exists) {
                $fail("A holiday named \"{$value}\" already exists in {$year}.");
            }
        };
    }

    public function index(Request $request)
    {
        // Opens on the current year, all months; anything invalid falls back to that.
        $year = $request->integer('year');
        $year = $year >= 2000 && $year <= 2100 ? $year : now()->year;
        $month = $request->integer('month');
        $month = $month >= 1 && $month <= 12 ? $month : null;

        $from = \Carbon\Carbon::create($year, $month ?? 1, 1);
        $to = $month ? $from->copy()->endOfMonth() : $from->copy()->endOfYear();

        $firstYear = Holiday::orderBy('start_date')->first()?->start_date->year ?? $year;
        $lastYear = Holiday::orderByDesc('end_date')->first()?->end_date->year ?? $year;

        return view('client.holiday.holiday', [
            'holidays' => Holiday::betweenDates($from, $to)->orderBy('start_date')->orderBy('id')->get(),
            'year' => $year,
            'month' => $month,
            'years' => range(max($lastYear, $year, now()->year + 1), min($firstYear, $year, now()->year)),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', $this->uniqueInYear($request)],
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'description' => 'nullable|string|max:1000',
        ]);

        try {
            Holiday::create([
                'name' => $validated['name'],
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'],
                'description' => $validated['description'] ?? null,
                'status' => true,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Holiday created successfully!',
            ], 200);
        } catch (Exception $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong. Please try again later.',
            ], 500);
        }
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', $this->uniqueInYear($request, (int) $id)],
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'description' => 'nullable|string|max:1000',
            'status' => 'required|in:0,1',
        ]);

        try {
            $holiday = Holiday::findOrFail($id);

            $holiday->update([
                'name' => $validated['name'],
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'],
                'description' => $validated['description'] ?? null,
                'status' => $validated['status'],
            ]);

            return response()->json(['success' => true, 'message' => 'Holiday updated successfully!'], 200);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['success' => false, 'message' => 'Holiday not found.'], 404);
        } catch (Exception $e) {
            report($e);
            return response()->json(['success' => false, 'message' => 'Something went wrong. Please try again later.'], 500);
        }
    }

    public function status(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:0,1',
        ]);

        try {
            $holiday = Holiday::find($id);

            if (! $holiday) {
                return response()->json(['success' => false, 'message' => 'Holiday not found.'], 404);
            }

            $holiday->status = $request->status;
            $holiday->save();

            return response()->json([
                'success' => true,
                'status' => $holiday->status,
                'message' => 'Status updated successfully.',
            ], 200);
        } catch (Exception $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong. Please try again later.',
            ], 500);
        }
    }
}
