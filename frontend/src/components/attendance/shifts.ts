/** Types and helpers for shifts, rotations, assignments and change requests. */

import type { WorkShift } from "./attendance";

export type ShiftRules = {
  start: string;
  end: string;
  break_minutes: number;
  working_minutes: number;
  late_grace_minutes: number;
  early_leave_grace_minutes: number;
  follows_daylight_saving: boolean;
  effective_from: string | null;
};

export type ShiftDef = ShiftRules & {
  id: string;
  name: string;
  color: string | null;
  start_time: string;
  end_time: string;
  overnight: boolean;
  is_default: boolean;
  is_active: boolean;
  next_change: ShiftRules | null;
};

export type RotationPart = { work_shift_id: string | null; days: number; off?: boolean; shift?: { id: string; name: string; color: string | null } | null };

export type Rotation = {
  id: string;
  name: string;
  cycle_days: number;
  pattern: RotationPart[];
  people?: number;
  next_change: { effective_from: string; pattern: RotationPart[] } | null;
};

export type Assignment = {
  id: string;
  employee_id: string;
  type: "fixed" | "rotation";
  source: "manual" | "request";
  shift: { id: string; name: string; color: string | null } | null;
  rotation: { id: string; name: string } | null;
  rotation_start_date: string | null;
  start_date: string;
  end_date: string | null;
  started: boolean;
};

export type ScheduleRow = {
  employee: { id: string; full_name: string; job_title: string | null; working_hours_per_day: number };
  current: Assignment | null;
  hours_mismatch: boolean;
  can_manage: boolean;
  days: { date: string; shift: WorkShift }[];
};

export type RequestStatus = "pending" | "info_requested" | "approved" | "declined" | "cancelled" | "withdrawn";

export type ShiftChange = {
  id: string;
  employee: { id: string; full_name: string };
  shift: { id: string; name: string; start: string; end: string; color: string | null } | null;
  start_date: string;
  end_date: string;
  reason: string;
  status: RequestStatus;
  requested_by: string | null;
  approval_request_id: string | null;
  created_at: string | null;
  decided_at: string | null;
  withdrawn_at: string | null;
  can_withdraw: boolean;
};

export type HoursChange = {
  id: string;
  employee: { id: string; full_name: string };
  current_hours: number;
  requested_hours: number;
  effective_from: string;
  applied_from: string | null;
  reason: string;
  status: RequestStatus;
  requested_by: string | null;
  created_at: string | null;
};

export const REQUEST_STATUS: Record<RequestStatus, { tone: string; label: string }> = {
  pending: { tone: "amber", label: "Waiting for approval" },
  info_requested: { tone: "amber", label: "Needs your answer" },
  approved: { tone: "green", label: "Approved" },
  declined: { tone: "red", label: "Declined" },
  cancelled: { tone: "gray", label: "Cancelled" },
  withdrawn: { tone: "gray", label: "Withdrawn" },
};

export const SOURCE_LABEL: Record<string, string> = {
  default: "Default shift",
  assigned: "Fixed shift",
  rotation: "Rotation",
  request: "Approved change",
};

/** Minutes as "8h 30m" (or "8h"). */
export function duration(minutes: number) {
  const hoursPart = Math.floor(minutes / 60);
  const rest = minutes % 60;
  return rest === 0 ? `${hoursPart}h` : `${hoursPart}h ${rest}m`;
}

/** Hours like 7.5 as "7.5 h". */
export function hoursText(value: number) {
  return `${Number(value)} h`;
}

/** yyyy-mm-dd for a Date, in local time. */
export function isoDate(date: Date) {
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;
}

export function addDays(date: string, days: number) {
  const value = new Date(`${date}T12:00:00`);
  value.setDate(value.getDate() + days);
  return isoDate(value);
}

export function weekdayShort(date: string) {
  return new Date(`${date}T12:00:00`).toLocaleDateString(undefined, { weekday: "short" });
}

export function dayOfMonth(date: string) {
  return new Date(`${date}T12:00:00`).getDate();
}

/** Monday of the week the date is in. */
export function mondayOf(date: string) {
  const value = new Date(`${date}T12:00:00`);
  const offset = (value.getDay() + 6) % 7;
  value.setDate(value.getDate() - offset);
  return isoDate(value);
}

export const PALETTE = ["#315ee8", "#16845b", "#b06a00", "#5b3cc4", "#c13d4b", "#0e7c86", "#748198"];
