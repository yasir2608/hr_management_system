<?php

namespace Database\Seeders\MultiCompany;

use App\Attendance\ChangeRequests;
use App\Attendance\ShiftSchedule;
use App\Models\CompanyPreference;
use App\Models\ShiftAssignment;
use App\Models\ShiftChangeRequest;
use App\Models\ShiftRotation;
use App\Models\WorkingHoursChangeRequest;
use App\Models\WorkShift;
use App\Support\Activity;

/**
 * Shift scheduling: named shifts with versioned times, rotations, who works what, the
 * company's approval chains for shift and working hours changes, and those requests.
 *
 * schedules() runs before attendance (so clock-ins follow each person's shift); requests()
 * runs after it, for today onwards, as the app only allows changes from today.
 *
 * - shifts: name => [start, end, break minutes, late grace, early leave grace, colour, default, follows DST, later versions]
 * - rotations: name => [[shift name or null for a day off, days], ...]
 * - assignments: [employee number, "shift"|"rotation", name, start, end or null]
 * - shift_requests: [employee number, shift name, days from today, days, outcome, reason]
 * - hours_requests: [employee number, hours a day, days from today, outcome, reason]
 */
final class ShiftBuilder
{
    public function __construct(
        private readonly ChangeRequests $changeRequests,
        private readonly ShiftSchedule $schedule,
        private readonly ApprovalOutcomes $outcomes,
    ) {}

    public function schedules(SeedContext $context): void
    {
        $manager = $context->hr();

        foreach ($context->spec['shifts'] ?? [] as $name => $definition) {
            [$start, $end, $break, $grace, $earlyGrace, $color, $default] = $definition;
            $shift = WorkShift::query()->create(['name' => $name, 'color' => $color, 'is_default' => $default, 'is_active' => $definition['active'] ?? true]);
            $shift->setRules([
                'start_time' => $start, 'end_time' => $end, 'break_minutes' => $break, 'late_grace_minutes' => $grace,
                'early_leave_grace_minutes' => $earlyGrace, 'follows_daylight_saving' => $definition[7] ?? true,
            ], null, $manager->id);

            // A later change of times keeps past days judged by the old ones.
            foreach ($definition['versions'] ?? [] as [$from, $rules]) {
                $shift->setRules($rules, SeedContext::date($from), $manager->id);
            }

            $context->shifts[$name] = $shift;
        }

        foreach ($context->spec['rotations'] ?? [] as $name => $pattern) {
            $rotation = ShiftRotation::query()->create(['name' => $name]);
            $rotation->setPattern(array_map(fn (array $step): array => [
                'work_shift_id' => $step[0] === null ? null : $context->shifts[$step[0]]->id, 'days' => $step[1],
            ], $pattern), null, $manager->id);
            $context->rotations[$name] = $rotation;
        }

        foreach ($context->spec['assignments'] ?? [] as [$number, $kind, $name, $start, $end]) {
            $startDate = SeedContext::date($start);
            ShiftAssignment::query()->create([
                'employee_id' => $context->employee($number)->id,
                'work_shift_id' => $kind === 'shift' ? $context->shifts[$name]->id : null,
                'shift_rotation_id' => $kind === 'rotation' ? $context->rotations[$name]->id : null,
                'rotation_start_date' => $kind === 'rotation' ? $startDate : null,
                'start_date' => $startDate,
                'end_date' => $end === null ? null : SeedContext::date($end),
                'source' => ShiftAssignment::SOURCE_MANUAL,
                'created_by' => $manager->id,
            ]);
        }

        $chains = $context->spec['approval_chains'] ?? [];
        if ($chains !== []) {
            $preferences = CompanyPreference::query()->firstOrFail();
            $preferences->forceFill([
                'shift_change_approval' => isset($chains['shift']) ? $this->chain($context, $chains['shift']) : null,
                'working_hours_change_approval' => isset($chains['hours']) ? $this->chain($context, $chains['hours']) : null,
            ])->save();
        }
    }

    public function requests(SeedContext $context): void
    {
        $preferences = CompanyPreference::current();

        foreach ($context->spec['shift_requests'] ?? [] as [$number, $shiftName, $offset, $days, $outcome, $reason]) {
            $employee = $context->employee($number)->load('manager.manager');
            $shift = $context->shifts[$shiftName];
            $start = now()->addDays(max(1, $offset))->toDateString();
            $end = now()->addDays(max(1, $offset) + $days - 1)->toDateString();
            $requester = $context->userOf($number) ?? $context->hr();
            $current = collect($this->schedule->forEmployees(collect([$employee]), $start, $end)[$employee->id])
                ->map(fn (?array $day): string => $day['name'] ?? 'No shift')->unique()->implode(', ');
            $dates = $start === $end ? $start : "{$start} to {$end}";

            SeedContext::actingAs($requester, function () use ($context, $employee, $shift, $start, $end, $reason, $requester, $current, $dates, $outcome, $preferences): void {
                $change = ShiftChangeRequest::query()->create([
                    'employee_id' => $employee->id, 'work_shift_id' => $shift->id, 'start_date' => $start, 'end_date' => $end,
                    'reason' => $reason, 'status' => ShiftChangeRequest::STATUS_PENDING, 'requested_by' => $requester->id,
                ]);
                Activity::record('attendance.shift_change_requested', "Shift change to {$shift->name} requested for {$employee->fullName()} ({$dates})", $change);

                $rules = $shift->toShift($start);
                $this->changeRequests->submit($change, 'shift_change', $requester, $employee, "Shift change for {$employee->fullName()}", [
                    'dates' => $dates, 'current_shift' => $current,
                    'requested_shift' => $rules ? "{$shift->name} ({$rules['start']}–{$rules['end']})" : $shift->name, 'reason' => $reason,
                ], $preferences->shiftChangeApproval());

                if (($change = $change->fresh())->approval !== null) {
                    $this->outcomes->settle($context, $change->approval, $outcome);
                }
            });
        }

        foreach ($context->spec['hours_requests'] ?? [] as [$number, $hours, $offset, $outcome, $reason]) {
            $employee = $context->employee($number)->refresh()->load('manager.manager');
            $requester = $context->userOf($number) ?? $context->hr();
            $from = now()->addDays(max(0, $offset))->toDateString();
            $current = $employee->workingHoursPerDay();

            SeedContext::actingAs($requester, function () use ($context, $employee, $hours, $from, $current, $reason, $requester, $outcome, $preferences): void {
                $change = WorkingHoursChangeRequest::query()->create([
                    'employee_id' => $employee->id, 'current_hours' => $current, 'requested_hours' => $hours, 'effective_from' => $from,
                    'reason' => $reason, 'status' => WorkingHoursChangeRequest::STATUS_PENDING, 'requested_by' => $requester->id,
                ]);
                Activity::record('employee.working_hours_change_requested', "Working hours change to {$hours} h/day requested for {$employee->fullName()} from {$from}", $change);

                $this->changeRequests->submit($change, 'working_hours_change', $requester, $employee, "Working hours change for {$employee->fullName()}", [
                    'current_hours' => "{$current} hours a day", 'requested_hours' => "{$hours} hours a day", 'from' => $from, 'reason' => $reason,
                    'note' => 'Daily hours do not change pay by themselves. Check the pay record if pay depends on hours.',
                ], $preferences->workingHoursChangeApproval());

                if (($change = $change->fresh())->approval !== null) {
                    $this->outcomes->settle($context, $change->approval, $outcome);
                }
            });

            $context->employees[$number] = $employee->refresh();
        }
    }

    /**
     * Turns "user:<employee number>" into "user:<user id>".
     *
     * @param  list<string>  $steps
     * @return list<string>
     */
    private function chain(SeedContext $context, array $steps): array
    {
        return array_map(fn (string $step): string => str_starts_with($step, 'user:') ? 'user:'.$context->userOf(substr($step, 5))->id : $step, $steps);
    }
}
