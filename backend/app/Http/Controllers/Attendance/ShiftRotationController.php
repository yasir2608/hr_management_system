<?php

namespace App\Http\Controllers\Attendance;

use App\Attendance\ShiftSchedule;
use App\Http\Controllers\Controller;
use App\Models\ShiftAssignment;
use App\Models\ShiftRotation;
use App\Models\WorkShift;
use App\Support\Activity;
use App\Tenancy\CurrentCompany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Rotation patterns, e.g. 7 days Early then 7 days Late, or 4 days Night then 4 days off, repeating.
 * A pattern change applies from a date (default today), so past days keep the pattern they had.
 */
class ShiftRotationController extends Controller
{
    public function index(): JsonResponse
    {
        $shifts = WorkShift::query()->get()->keyBy('id');
        $inUse = ShiftAssignment::query()->whereNotNull('shift_rotation_id')->selectRaw('shift_rotation_id, count(distinct employee_id) as people')->groupBy('shift_rotation_id')->pluck('people', 'shift_rotation_id');

        return response()->json(['data' => ShiftRotation::query()->with('versions')->orderBy('name')->get()
            ->map(fn (ShiftRotation $rotation): array => [...self::present($rotation, $shifts), 'people' => (int) ($inUse[$rotation->id] ?? 0)])]);
    }

    public function store(Request $request, CurrentCompany $company): JsonResponse
    {
        $data = $this->validated($request, $company);

        $rotation = DB::transaction(function () use ($data, $request): ShiftRotation {
            $rotation = ShiftRotation::query()->create(['name' => $data['name']]);
            $rotation->setPattern($data['pattern'], null, $request->user()->id);

            return $rotation;
        });
        Activity::record('attendance.rotation_added', "Rotation {$rotation->name} added", $rotation, ['pattern' => $data['pattern']]);

        return response()->json(self::present($rotation->load('versions'), WorkShift::query()->get()->keyBy('id')), 201);
    }

    public function update(Request $request, ShiftRotation $rotation, CurrentCompany $company): JsonResponse
    {
        $data = $this->validated($request, $company, $rotation);
        $from = $request->validate(['effective_from' => ['nullable', 'date_format:Y-m-d']])['effective_from'] ?? now()->toDateString();
        $before = $rotation->patternOn($from);

        DB::transaction(function () use ($rotation, $data, $from, $request, $before): void {
            $rotation->fill(['name' => $data['name']])->save();
            if ($data['pattern'] !== $before) {
                $rotation->setPattern($data['pattern'], $from, $request->user()->id);
                if ($from < ShiftSchedule::finishedBefore()) {
                    ShiftSchedule::forgetFinishedDays($from, ShiftAssignment::query()->where('shift_rotation_id', $rotation->id)->pluck('employee_id')->unique()->values()->all());
                }
            }
        });

        Activity::record('attendance.rotation_updated', "Rotation {$rotation->name} changed from {$from}", $rotation, ['changes' => ['pattern' => ['old' => $before, 'new' => $data['pattern']]]]);

        return response()->json(self::present($rotation->load('versions'), WorkShift::query()->get()->keyBy('id')));
    }

    public function destroy(ShiftRotation $rotation): JsonResponse
    {
        if (ShiftAssignment::query()->where('shift_rotation_id', $rotation->id)->exists()) {
            throw ValidationException::withMessages(['rotation' => "{$rotation->name} is given to employees. Remove or end those assignments first."]);
        }

        $rotation->delete();
        Activity::record('attendance.rotation_removed', "Rotation {$rotation->name} removed", $rotation);

        return response()->json(['message' => 'Rotation removed.']);
    }

    /**
     * @return array{name: string, pattern: list<array{work_shift_id: ?string, days: int}>}
     */
    private function validated(Request $request, CurrentCompany $company, ?ShiftRotation $rotation = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('shift_rotations', 'name')->where('company_id', $company->id())->ignore($rotation?->id)],
            'pattern' => ['required', 'array', 'min:1', 'max:14'],
            'pattern.*.work_shift_id' => ['nullable', Rule::exists('work_shifts', 'id')->where('company_id', $company->id())->where('is_active', true)],
            'pattern.*.days' => ['required', 'integer', 'between:1,60'],
        ], [
            'name.unique' => 'There is already a rotation with this name.',
            'pattern.required' => 'Add at least two parts to the rotation.',
            'pattern.min' => 'Add at least two parts to the rotation.',
            'pattern.*.work_shift_id.exists' => 'Choose one of the company’s active shifts, or a day off.',
            'pattern.*.days.between' => 'Each part of a rotation lasts 1 to 60 days.',
        ]);

        $pattern = collect($data['pattern'])->map(fn (array $step): array => ['work_shift_id' => $step['work_shift_id'] ?? null, 'days' => (int) $step['days']])->values()->all();
        if (count($pattern) < 2) {
            throw ValidationException::withMessages(['pattern' => 'A rotation needs at least two parts. For one shift all the time, assign a fixed shift.']);
        }
        if (collect($pattern)->every(fn (array $step): bool => $step['work_shift_id'] === null)) {
            throw ValidationException::withMessages(['pattern' => 'A rotation needs at least one shift, not only days off.']);
        }

        return ['name' => $data['name'], 'pattern' => $pattern];
    }

    /**
     * @param  Collection<string, WorkShift>  $shifts
     * @return array<string, mixed>
     */
    public static function present(ShiftRotation $rotation, Collection $shifts): array
    {
        $pattern = $rotation->pattern();
        $next = $rotation->versions->filter(fn ($version): bool => $version->effective_from !== null && $version->effective_from->toDateString() > now()->toDateString())
            ->sortBy(fn ($version): string => $version->effective_from->toDateString())->first();

        return [
            'id' => $rotation->id,
            'name' => $rotation->name,
            'cycle_days' => ShiftRotation::cycleDays($pattern),
            'pattern' => collect($pattern)->map(fn (array $step): array => [
                'work_shift_id' => $step['work_shift_id'] ?? null,
                'days' => (int) $step['days'],
                'off' => ($step['work_shift_id'] ?? null) === null,
                'shift' => ($shift = $shifts->get($step['work_shift_id'] ?? '')) ? ['id' => $shift->id, 'name' => $shift->name, 'color' => $shift->color] : null,
            ])->values()->all(),
            'next_change' => $next ? ['effective_from' => $next->effective_from->toDateString(), 'pattern' => $next->pattern] : null,
        ];
    }
}
