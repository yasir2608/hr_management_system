"use client";

import { useEffect, useState } from "react";
import { Banner, Button, Field, Modal } from "@/components/ui";
import { api, ApiError } from "@/lib/api";
import { shiftLabel, type WorkShift } from "./attendance";
import { isoDate, type ShiftDef } from "./shifts";

type Person = { id: string; full_name: string } | null;

function asError(caught: unknown, fallback: string) {
  return caught instanceof ApiError ? caught : new ApiError(fallback, 0);
}

/**
 * Ask for another shift for some days (1–31, today or later). `person` is set when a manager or
 * HR asks for someone else; `approval` names who approves.
 */
export function ShiftChangeModal({ person, approval, onClose, onDone }: { person: Person; approval?: string; onClose: () => void; onDone: (message: string) => void }) {
  const today = isoDate(new Date());
  const [shifts, setShifts] = useState<ShiftDef[]>([]);
  const [form, setForm] = useState({ work_shift_id: "", start_date: today, end_date: today, reason: "" });
  const [current, setCurrent] = useState<{ date: string; shift: WorkShift }[] | null>(null);
  const [error, setError] = useState<ApiError | null>(null);

  useEffect(() => {
    api<{ data: ShiftDef[] }>("/attendance/shifts").then((result) => {
      setShifts(result.data);
      setForm((value) => ({ ...value, work_shift_id: value.work_shift_id || result.data[0]?.id || "" }));
    }).catch(() => setShifts([]));
  }, []);

  useEffect(() => {
    // Only for oneself: the current shifts for the chosen days.
    if (person || !form.start_date || !form.end_date || form.end_date < form.start_date) return;
    api<{ days: { date: string; shift: WorkShift }[] }>("/me/shifts", { query: { from: form.start_date, to: form.end_date } })
      .then((result) => setCurrent(result.days)).catch(() => setCurrent(null));
  }, [person, form.start_date, form.end_date]);

  async function send() {
    setError(null);
    try {
      const result = await api<{ message: string }>("/shift-changes", { body: { ...form, employee_id: person?.id } });
      onDone(result.message);
    } catch (caught) {
      setError(asError(caught, "Could not send the request."));
    }
  }

  const currentNames = current && !person ? Array.from(new Set(current.map((day) => shiftLabel(day.shift)))).join(", ") : null;

  return (
    <Modal title={person ? `Request a shift change for ${person.full_name}` : "Request a shift change"} onClose={onClose} footer={<><button className="btn" onClick={onClose}>Cancel</button><Button className="btn primary" onClick={() => send()}>Send request</Button></>}>
      {error && <Banner tone="error">{error.message}</Banner>}
      <div className="formgrid">
        <Field label="Shift wanted" required full error={error?.errors.work_shift_id?.[0] ?? error?.errors.employee_id?.[0]}>
          <select value={form.work_shift_id} onChange={(event) => setForm({ ...form, work_shift_id: event.target.value })}>
            {shifts.map((shift) => <option key={shift.id} value={shift.id}>{shift.name} ({shift.start_time}–{shift.end_time})</option>)}
          </select>
        </Field>
        <Field label="First day" required error={error?.errors.start_date?.[0]}><input className="input" type="date" min={today} value={form.start_date} onChange={(event) => setForm({ ...form, start_date: event.target.value, end_date: form.end_date < event.target.value ? event.target.value : form.end_date })} /></Field>
        <Field label="Last day" required hint="Up to 31 days. For longer, ask HR to change the assignment." error={error?.errors.end_date?.[0]}><input className="input" type="date" min={form.start_date} value={form.end_date} onChange={(event) => setForm({ ...form, end_date: event.target.value })} /></Field>
        <Field label="Reason" required full error={error?.errors.reason?.[0]}><textarea className="input" value={form.reason} onChange={(event) => setForm({ ...form, reason: event.target.value })} placeholder="The approver will read this." /></Field>
      </div>
      {currentNames && <p className="tiny">Your shifts on these days now: {currentNames}.</p>}
      <p className="tiny">{approval ? `Approval: ${approval}.` : ""} Once approved, the shift applies on these days only, then your usual shift or rotation carries on.</p>
    </Modal>
  );
}

/** Ask to change daily working hours from a date (today or later). */
export function HoursChangeModal({ person, currentHours, approval, onClose, onDone }: { person: Person; currentHours?: number; approval?: string; onClose: () => void; onDone: (message: string) => void }) {
  const today = isoDate(new Date());
  const [form, setForm] = useState({ working_hours_per_day: currentHours ? String(currentHours) : "8", effective_from: today, reason: "" });
  const [error, setError] = useState<ApiError | null>(null);

  async function send() {
    setError(null);
    try {
      const result = await api<{ message: string }>("/working-hours-changes", { body: { ...form, working_hours_per_day: Number(form.working_hours_per_day), employee_id: person?.id } });
      onDone(result.message);
    } catch (caught) {
      setError(asError(caught, "Could not send the request."));
    }
  }

  return (
    <Modal title={person ? `Request a working hours change for ${person.full_name}` : "Request a working hours change"} onClose={onClose} footer={<><button className="btn" onClick={onClose}>Cancel</button><Button className="btn primary" onClick={() => send()}>Send request</Button></>}>
      {error && <Banner tone="error">{error.message}</Banner>}
      <div className="formgrid">
        <Field label="Hours per day" required hint={currentHours !== undefined ? `Now: ${currentHours} hours a day. Quarter hours allowed, 1 to 24.` : "Quarter hours allowed, 1 to 24."} error={error?.errors.working_hours_per_day?.[0] ?? error?.errors.employee_id?.[0]}>
          <input className="input" type="number" min={1} max={24} step={0.25} value={form.working_hours_per_day} onChange={(event) => setForm({ ...form, working_hours_per_day: event.target.value })} />
        </Field>
        <Field label="From" required hint="If approved after this date, it starts on the day of approval." error={error?.errors.effective_from?.[0]}>
          <input className="input" type="date" min={today} value={form.effective_from} onChange={(event) => setForm({ ...form, effective_from: event.target.value })} />
        </Field>
        <Field label="Reason" required full error={error?.errors.reason?.[0]}><textarea className="input" value={form.reason} onChange={(event) => setForm({ ...form, reason: event.target.value })} placeholder="The approver will read this." /></Field>
      </div>
      <p className="tiny">{approval ? `Approval: ${approval}. ` : ""}Days before the change keep the old hours. Short days are measured against the new hours from the start date.</p>
    </Modal>
  );
}
