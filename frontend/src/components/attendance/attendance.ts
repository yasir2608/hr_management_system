export type Shift = {
  id: string;
  clock_in_local: string;
  clock_out_local: string | null;
  clock_in_timezone: string;
  work_date: string | null;
  minutes: number;
  source: string;
  note: string | null;
  on_break?: boolean;
  employee?: { id: string; full_name: string };
  day_status?: DayStatus | null;
  short_by_minutes?: number;
  tags?: DayTag[];
  late_by_minutes?: number;
  left_early_by_minutes?: number;
};

export type DayStatus = "complete" | "short" | "in_progress" | "missing_clock_out" | "absent" | "on_leave" | "holiday" | "day_off" | "not_clocked_in" | "upcoming" | "not_tracked";

export type DayTag = "late" | "left_early";

export type Day = {
  date: string;
  status: DayStatus;
  is_working_day: boolean;
  holiday: string | null;
  leave: { type: string | null; half_day: boolean } | null;
  expected_minutes: number;
  minutes: number;
  short_by_minutes: number;
  late_by_minutes: number;
  left_early_by_minutes: number;
  tags: DayTag[];
  shifts: Shift[];
  shift?: WorkShift;
};

export type MonthSummary = {
  month: string;
  days: Day[];
  total_minutes: number;
  days_worked: number;
  short_days: number;
  absent_days: number;
  leave_days: number;
  holidays: number;
  late_days: number;
  left_early_days: number;
};

/** The shift for a day (see the API's ShiftSchedule). local_start/local_end are the real local times that day. */
export type DayShift = {
  id: string | null;
  name: string;
  start?: string;
  end?: string;
  local_start?: string;
  local_end?: string;
  color?: string | null;
  source?: "default" | "assigned" | "rotation" | "request";
  off?: boolean;
  rotation?: string;
  late_grace_minutes?: number;
  working_minutes?: number;
  follows_daylight_saving?: boolean;
};

export type WorkShift = DayShift | null;

/** "Morning 06:00–14:00", or "Day off". */
export function shiftLabel(shift: WorkShift | undefined) {
  if (!shift) return "No shift";
  if (shift.off) return "Day off";
  return `${shift.name} ${shift.local_start ?? shift.start}–${shift.local_end ?? shift.end}`;
}

export function hours(minutes: number) {
  return `${Math.floor(minutes / 60)}h ${String(minutes % 60).padStart(2, "0")}m`;
}

export function timeOf(local: string | null) {
  return local ? local.slice(11, 16) : "—";
}

/** Badge tone and label for each day status. */
export const DAY_STATUS: Record<DayStatus, { tone: string; label: string }> = {
  complete: { tone: "green", label: "Complete" },
  short: { tone: "amber", label: "Short" },
  in_progress: { tone: "blue", label: "In progress" },
  missing_clock_out: { tone: "red", label: "Missing clock-out" },
  absent: { tone: "red", label: "Absent" },
  on_leave: { tone: "blue", label: "On leave" },
  holiday: { tone: "gray", label: "Holiday" },
  day_off: { tone: "gray", label: "Day off" },
  not_clocked_in: { tone: "gray", label: "Not clocked in yet" },
  upcoming: { tone: "gray", label: "Upcoming" },
  not_tracked: { tone: "gray", label: "Not tracked" },
};

export const DAY_TAG: Record<DayTag, { tone: string; label: string }> = {
  late: { tone: "amber", label: "Late" },
  left_early: { tone: "amber", label: "Left early" },
};
