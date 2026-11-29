<?php

namespace App\Http\Controllers\Attendance;

use App\Attendance\ShiftSchedule;
use App\Http\Controllers\Controller;
use App\Models\ShiftAssignment;
use App\Models\ShiftChangeRequest;
use App\Models\ShiftRotation;
use App\Models\WorkShift;
use App\Support\Activity;
use App\Tenancy\CurrentCompany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The company's named shifts. People who manage shift schedules set names, times, break, grace
 * periods and daylight-saving behaviour; everyone can read them (for requests).
 *
 * Times and rules change from a date (default today), so past days keep the rules they had.
 * Names, colours, the default and active flags are not dated.
 */
class WorkShiftController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => WorkShift::query()->with('versions')->when(! $request->boolean('all'), fn ($query) => $query->where('is_active', true))
            ->orderByDesc('is_default')->orderBy('name')->get()->map(fn (WorkShift $shift): array => self::present($shift))]);
    }

    public function store(Request $request, CurrentCompany $company): JsonResponse
    {
        $data = $this->validated($request, $company);

        $shift = DB::transaction(function () use ($data, $request): WorkShift {
            // The first shift a company adds becomes its default.
            $isDefault = ($data['is_default'] ?? false) || ! WorkShift::query()->where('is_default', true)->exists();
            if ($isDefault) {
                WorkShift::query()->where('is_default', true)->update(['is_default' => false]);
            }

            $shift = WorkShift::query()->create(['name' => $data['name'], 'color' => $data['color'] ?? null, 'is_default' => $isDefault, 'is_active' => true]);
            $shift->setRules([
                'break_minutes' => 0, 'late_grace_minutes' => 0, 'early_leave_grace_minutes' => 0, 'follows_daylight_saving' => true,
                ...array_intersect_key($data, array_flip(WorkShift::RULES)),
            ], null, $request->user()->id);

            return $shift;
        });

        Activity::record('attendance.shift_added', "Shift {$shift->name} added", $shift);

        return response()->json(self::present($shift->load('versions')), 201);
    }

    public function update(Request $request, WorkShift $shift, CurrentCompany $company): JsonResponse
    {
        $data = $this->validated($request, $company, $shift);

        if (($data['is_active'] ?? true) === false && ($data['is_default'] ?? $shift->is_default)) {
            throw ValidationException::withMessages(['is_active' => 'Make another shift the default before turning this one off.']);
        }

        $rules = array_intersect_key($data, array_flip(WorkShift::RULES));
        $from = $data['effective_from'] ?? now()->toDateString();
        $before = $shift->versionOn($from)?->rules();

        DB::transaction(function () use ($shift, $data, $rules, $from, $request): void {
            if ($data['is_default'] ?? false) {
                WorkShift::query()->whereKeyNot($shift->id)->where('is_default', true)->update(['is_default' => false]);
            }
            $shift->fill(collect($data)->only(['name', 'color', 'is_default', 'is_active'])->all())->save();

            if ($rules !== []) {
                $shift->setRules($rules, $from, $request->user()->id);
                // Changing rules from a past date re-judges those days on purpose.
                if ($from < ShiftSchedule::finishedBefore()) {
                    ShiftSchedule::forgetFinishedDays($from);
                }
            }
        });

        Activity::record('attendance.shift_updated', "Shift {$shift->name} changed".($rules !== [] ? " from {$from}" : ''), $shift, [
            'changes' => [...Activity::changes($shift)['changes'] ?? [], ...($rules !== [] ? ['rules' => ['old' => $before, 'new' => $shift->load('versions')->versionOn($from)?->rules()]] : [])],
        ]);

        return response()->json(self::present($shift->load('versions')));
    }

    /**
     * A shift that is in use (an assignment, rotation or request) can only be turned off, so history still reads.
     */
    public function destroy(WorkShift $shift): JsonResponse
    {
        $used = ShiftAssignment::query()->where('work_shift_id', $shift->id)->exists()
            || ShiftChangeRequest::query()->where('work_shift_id', $shift->id)->exists()
            || ShiftRotation::query()->with('versions')->get()->contains(fn (ShiftRotation $rotation): bool => in_array($shift->id, $rotation->shiftIds(), true));

        if ($used) {
            throw ValidationException::withMessages(['shift' => "{$shift->name} is in use by an assignment, rotation or request. Turn it off instead."]);
        }

        if ($shift->is_default && WorkShift::query()->whereKeyNot($shift->id)->exists()) {
            throw ValidationException::withMessages(['shift' => 'Make another shift the default before removing this one.']);
        }

        $shift->delete();
        Activity::record('attendance.shift_removed', "Shift {$shift->name} removed", $shift);

        return response()->json(['message' => 'Shift removed.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, CurrentCompany $company, ?WorkShift $shift = null): array
    {
        $required = $shift === null ? 'required' : 'sometimes';

        $data = $request->validate([
            'name' => [$required, 'string', 'max:80', Rule::unique('work_shifts', 'name')->where('company_id', $company->id())->ignore($shift?->id)],
            'start_time' => [$required, 'date_format:H:i'],
            'end_time' => [$required, 'date_format:H:i'],
            'break_minutes' => ['sometimes', 'integer', 'between:0,240'],
            'late_grace_minutes' => [$required, 'integer', 'between:0,240'],
            'early_leave_grace_minutes' => ['sometimes', 'integer', 'between:0,240'],
            'follows_daylight_saving' => ['sometimes', 'boolean'],
            'effective_from' => ['nullable', 'date_format:Y-m-d'],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'name.unique' => 'There is already a shift with this name.',
            'late_grace_minutes.between' => 'The grace period can be up to 240 minutes.',
            'early_leave_grace_minutes.between' => 'The grace period can be up to 240 minutes.',
            'break_minutes.between' => 'A break can be up to 240 minutes.',
            'color.regex' => 'Choose a colour like #315ee8.',
        ], ['late_grace_minutes' => 'grace period', 'start_time' => 'start', 'end_time' => 'end']);

        $current = $shift?->versionOn($data['effective_from'] ?? now()->toDateString());
        $start = $data['start_time'] ?? $current?->start();
        $end = $data['end_time'] ?? $current?->end();
        if ($start !== null && $start === $end) {
            throw ValidationException::withMessages(['end_time' => 'The shift must end at a different time from when it starts.']);
        }

        if ($start !== null && $end !== null) {
            [$startHour, $startMinute] = array_map('intval', explode(':', $start));
            [$endHour, $endMinute] = array_map('intval', explode(':', $end));
            $length = ($endHour * 60 + $endMinute) - ($startHour * 60 + $startMinute);
            $length = $length <= 0 ? $length + 1440 : $length;
            if (($data['break_minutes'] ?? $current?->break_minutes ?? 0) >= $length) {
                throw ValidationException::withMessages(['break_minutes' => 'The break must be shorter than the shift.']);
            }
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(WorkShift $shift): array
    {
        $today = now()->toDateString();
        $rules = $shift->toShift($today) ?? [];
        $next = $shift->nextVersionAfter($today);

        return [
            ...$rules,
            'id' => $shift->id,
            'name' => $shift->name,
            'color' => $shift->color,
            'start_time' => $rules['start'] ?? null,
            'end_time' => $rules['end'] ?? null,
            'overnight' => isset($rules['start'], $rules['end']) && $rules['end'] <= $rules['start'],
            'is_default' => (bool) $shift->is_default,
            'is_active' => (bool) $shift->is_active,
            // A change of times or rules already set to start later.
            'next_change' => $next?->rules(),
        ];
    }
}
