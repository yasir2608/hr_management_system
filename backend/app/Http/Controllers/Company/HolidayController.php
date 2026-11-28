<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Models\CompanyHoliday;
use App\Support\Activity;
use App\Tenancy\CurrentCompany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Public holidays and company days off. Nobody is marked absent on a holiday and holidays
 * do not count towards leave.
 */
class HolidayController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $year = (int) ($request->validate(['year' => ['nullable', 'integer', 'between:2000,2100']])['year'] ?? now()->year);

        return response()->json([
            'year' => $year,
            'data' => CompanyHoliday::query()->with('location:id,name')->whereYear('date', $year)->orderBy('date')->get()->map(fn (CompanyHoliday $holiday): array => self::present($holiday)),
        ]);
    }

    public function store(Request $request, CurrentCompany $company): JsonResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'name' => ['required', 'string', 'max:120'],
            'location_id' => ['nullable', Rule::exists('locations', 'id')->where('company_id', $company->id())],
        ], ['location_id.exists' => 'Choose a location of this company.']);

        // A company-wide holiday clashes with any holiday that day; a location's one with company-wide or its own.
        $locationId = $data['location_id'] ?? null;
        $clash = CompanyHoliday::query()->where('date', $data['date'])
            ->when($locationId !== null, fn ($query) => $query->where(fn ($inner) => $inner->whereNull('location_id')->orWhere('location_id', $locationId)))
            ->first();

        if ($clash !== null) {
            throw ValidationException::withMessages(['date' => "{$clash->name} is already on this day."]);
        }

        $holiday = CompanyHoliday::query()->create($data);
        Activity::record('company.holiday_added', "Holiday {$holiday->name} added for {$data['date']}", $holiday);

        return response()->json(self::present($holiday->load('location:id,name')), 201);
    }

    public function destroy(CompanyHoliday $holiday): JsonResponse
    {
        $holiday->delete();
        Activity::record('company.holiday_removed', "Holiday {$holiday->name} on {$holiday->date->toDateString()} removed", $holiday);

        return response()->json(['message' => 'Holiday removed.']);
    }

    /**
     * @return array<string, mixed>
     */
    private static function present(CompanyHoliday $holiday): array
    {
        return [
            'id' => $holiday->id,
            'date' => $holiday->date->toDateString(),
            'name' => $holiday->name,
            'location' => $holiday->location ? ['id' => $holiday->location->id, 'name' => $holiday->location->name] : null,
        ];
    }
}
