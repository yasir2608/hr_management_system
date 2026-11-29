"use client";

import { useCallback, useEffect, useState } from "react";
import { Badge, Banner, Button, EmptyState, Field, formatDate, Modal, Panel, SkeletonRows, Table } from "@/components/ui";
import { api, ApiError } from "@/lib/api";
import { duration, isoDate, PALETTE, type Rotation, type RotationPart, type ShiftDef } from "./shifts";

type ShiftForm = {
  id?: string;
  name: string;
  start_time: string;
  end_time: string;
  break_minutes: number;
  late_grace_minutes: number;
  early_leave_grace_minutes: number;
  follows_daylight_saving: boolean;
  color: string;
  is_default: boolean;
  effective_from: string;
};

const emptyShift = (): ShiftForm => ({
  name: "", start_time: "09:00", end_time: "17:30", break_minutes: 30, late_grace_minutes: 10, early_leave_grace_minutes: 0,
  follows_daylight_saving: true, color: PALETTE[0], is_default: false, effective_from: isoDate(new Date()),
});

function lengthMinutes(start: string, end: string) {
  const [sh, sm] = start.split(":").map(Number);
  const [eh, em] = end.split(":").map(Number);
  const length = eh * 60 + em - (sh * 60 + sm);
  return length <= 0 ? length + 1440 : length;
}

function asError(caught: unknown, fallback: string) {
  return caught instanceof ApiError ? caught : new ApiError(fallback, 0);
}

/** Shifts and rotations, for people who manage shift schedules. */
export function ShiftsTab() {
  const [shifts, setShifts] = useState<ShiftDef[] | null>(null);
  const [rotations, setRotations] = useState<Rotation[] | null>(null);
  const [error, setError] = useState<ApiError | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [form, setForm] = useState<ShiftForm | null>(null);
  const [rotationForm, setRotationForm] = useState<{ id?: string; name: string; pattern: RotationPart[]; effective_from: string; inUse: boolean } | null>(null);
  const [formError, setFormError] = useState<ApiError | null>(null);

  const load = useCallback(async () => {
    try {
      const [shiftResult, rotationResult] = await Promise.all([
        api<{ data: ShiftDef[] }>("/attendance/shifts", { query: { all: 1 } }),
        api<{ data: Rotation[] }>("/attendance/rotations"),
      ]);
      setShifts(shiftResult.data);
      setRotations(rotationResult.data);
    } catch (caught) {
      setError(asError(caught, "Could not load shifts."));
    }
  }, []);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- first load
    void load();
  }, [load]);

  async function saveShift() {
    if (!form) return;
    setFormError(null);
    const body = {
      name: form.name, start_time: form.start_time, end_time: form.end_time, break_minutes: Number(form.break_minutes) || 0,
      late_grace_minutes: Number(form.late_grace_minutes) || 0, early_leave_grace_minutes: Number(form.early_leave_grace_minutes) || 0,
      follows_daylight_saving: form.follows_daylight_saving, color: form.color || null, is_default: form.is_default,
      ...(form.id ? { effective_from: form.effective_from } : {}),
    };
    try {
      await api(form.id ? `/attendance/shifts/${form.id}` : "/attendance/shifts", { method: form.id ? "PUT" : "POST", body });
      setNotice(form.id ? `${form.name} saved.` : `${form.name} added.`);
      setForm(null);
      await load();
    } catch (caught) {
      setFormError(asError(caught, "Could not save the shift."));
    }
  }

  async function patchShift(shift: ShiftDef, body: Record<string, unknown>, message: string) {
    setError(null);
    try {
      await api(`/attendance/shifts/${shift.id}`, { method: "PUT", body });
      setNotice(message);
      await load();
    } catch (caught) {
      setError(asError(caught, "Could not change the shift."));
    }
  }

  async function removeShift(shift: ShiftDef) {
    setError(null);
    try {
      await api(`/attendance/shifts/${shift.id}`, { method: "DELETE" });
      setNotice(`${shift.name} removed.`);
      await load();
    } catch (caught) {
      setError(asError(caught, "Could not remove the shift."));
    }
  }

  async function saveRotation() {
    if (!rotationForm) return;
    setFormError(null);
    try {
      await api(rotationForm.id ? `/attendance/rotations/${rotationForm.id}` : "/attendance/rotations", {
        method: rotationForm.id ? "PUT" : "POST",
        body: { name: rotationForm.name, pattern: rotationForm.pattern.map((part) => ({ work_shift_id: part.work_shift_id || null, days: Number(part.days) || 1 })), ...(rotationForm.id ? { effective_from: rotationForm.effective_from } : {}) },
      });
      setNotice(`${rotationForm.name} saved.`);
      setRotationForm(null);
      await load();
    } catch (caught) {
      setFormError(asError(caught, "Could not save the rotation."));
    }
  }

  async function removeRotation(rotation: Rotation) {
    setError(null);
    try {
      await api(`/attendance/rotations/${rotation.id}`, { method: "DELETE" });
      setNotice(`${rotation.name} removed.`);
      await load();
    } catch (caught) {
      setError(asError(caught, "Could not remove the rotation."));
    }
  }

  const activeShifts = shifts?.filter((shift) => shift.is_active) ?? [];
  const shiftColor = (id: string | null) => shifts?.find((shift) => shift.id === id)?.color ?? "#748198";

  return (
    <div className="stack">
      {notice && <Banner tone="success">{notice}</Banner>}
      {error && <Banner tone="error">{error.message}</Banner>}

      <Panel
        title="Shifts"
        subtitle="The default shift applies to everyone without a fixed shift or rotation. Changing times asks from which date, so past days keep the times they had."
        right={<button className="btn primary" onClick={() => { setFormError(null); setForm({ ...emptyShift(), color: PALETTE[(shifts?.length ?? 0) % PALETTE.length], is_default: (shifts?.length ?? 0) === 0 }); }}>Add shift</button>}
        bodyless
      >
        {shifts && shifts.length === 0 ? (
          <EmptyState icon="◷" title="No shifts yet">Add your first shift — it becomes the default for everyone. Without shifts, nobody is marked late or as leaving early.</EmptyState>
        ) : (
          <Table headers={["Shift", "Times", "Break / working time", "Grace (late · early)", "Daylight saving", "", ""]}>
            {!shifts && <SkeletonRows rows={3} cols={7} person={false} />}
            {shifts?.map((shift) => (
              <tr key={shift.id} style={shift.is_active ? undefined : { opacity: 0.6 }}>
                <td>
                  <span className="shift-chip" style={{ ["--chip" as string]: shift.color ?? "#748198" }}><strong>{shift.name}</strong></span>{" "}
                  {shift.is_default && <Badge tone="blue" label="Default" />} {!shift.is_active && <Badge tone="gray" label="Off" />}
                </td>
                <td>
                  {shift.start_time}–{shift.end_time}{shift.overnight && <span className="tiny"> · overnight</span>}
                  {shift.next_change && <div className="tiny">From {formatDate(shift.next_change.effective_from)}: {shift.next_change.start}–{shift.next_change.end}</div>}
                </td>
                <td>{duration(shift.break_minutes)} · {duration(shift.working_minutes)}</td>
                <td>{shift.late_grace_minutes} min · {shift.early_leave_grace_minutes} min</td>
                <td>{shift.follows_daylight_saving ? "Follows local clock" : <span title="Times stay on standard (winter) time all year">Standard time all year</span>}</td>
                <td style={{ textAlign: "right", whiteSpace: "nowrap" }}>
                  <button className="btn" onClick={() => { setFormError(null); setForm({ id: shift.id, name: shift.name, start_time: shift.start_time, end_time: shift.end_time, break_minutes: shift.break_minutes, late_grace_minutes: shift.late_grace_minutes, early_leave_grace_minutes: shift.early_leave_grace_minutes, follows_daylight_saving: shift.follows_daylight_saving, color: shift.color ?? PALETTE[0], is_default: shift.is_default, effective_from: isoDate(new Date()) }); }}>Edit</button>
                </td>
                <td style={{ textAlign: "right", whiteSpace: "nowrap" }}>
                  {shift.is_active && !shift.is_default && <Button className="btn" onClick={() => patchShift(shift, { is_default: true }, `${shift.name} is now the default shift.`)}>Make default</Button>}{" "}
                  {shift.is_active
                    ? !shift.is_default && <Button className="btn" onClick={() => patchShift(shift, { is_active: false }, `${shift.name} turned off. It stays on existing assignments.`)}>Turn off</Button>
                    : <Button className="btn" onClick={() => patchShift(shift, { is_active: true }, `${shift.name} turned on.`)}>Turn on</Button>}{" "}
                  <Button className="btn" onClick={() => removeShift(shift)}>Remove</Button>
                </td>
              </tr>
            ))}
          </Table>
        )}
      </Panel>

      <Panel
        title="Rotations"
        subtitle="A repeating pattern of shifts and days off, e.g. 7 days Early then 7 days Late. Give it to people on the Schedule tab."
        right={<button className="btn primary" disabled={activeShifts.length === 0} onClick={() => { setFormError(null); setRotationForm({ name: "", pattern: [{ work_shift_id: activeShifts[0]?.id ?? null, days: 7 }, { work_shift_id: activeShifts[1]?.id ?? null, days: 7 }], effective_from: isoDate(new Date()), inUse: false }); }}>Add rotation</button>}
        bodyless
      >
        {rotations && rotations.length === 0 ? (
          <EmptyState icon="↻" title="No rotations yet">{activeShifts.length === 0 ? "Add shifts first." : "Add a rotation for people whose shifts change on a pattern."}</EmptyState>
        ) : (
          <Table headers={["Rotation", "Pattern", "Cycle", "People", ""]}>
            {!rotations && <SkeletonRows rows={2} cols={5} person={false} />}
            {rotations?.map((rotation) => (
              <tr key={rotation.id}>
                <td><strong>{rotation.name}</strong>{rotation.next_change && <div className="tiny">Pattern changes on {formatDate(rotation.next_change.effective_from)}</div>}</td>
                <td>
                  <div className="rotation-bar" aria-hidden="true">
                    {rotation.pattern.map((part, index) => <i key={index} style={{ flex: part.days, background: part.off ? "var(--line)" : (part.shift?.color ?? shiftColor(part.work_shift_id)) }} />)}
                  </div>
                  <div className="tiny" style={{ marginTop: 4 }}>{rotation.pattern.map((part) => `${part.days} × ${part.off ? "off" : part.shift?.name ?? "?"}`).join(" → ")}</div>
                </td>
                <td>{rotation.cycle_days} days</td>
                <td>{rotation.people ?? 0}</td>
                <td style={{ textAlign: "right", whiteSpace: "nowrap" }}>
                  <button className="btn" onClick={() => { setFormError(null); setRotationForm({ id: rotation.id, name: rotation.name, pattern: rotation.pattern.map((part) => ({ work_shift_id: part.work_shift_id, days: part.days })), effective_from: isoDate(new Date()), inUse: (rotation.people ?? 0) > 0 }); }}>Edit</button>{" "}
                  <Button className="btn" onClick={() => removeRotation(rotation)}>Remove</Button>
                </td>
              </tr>
            ))}
          </Table>
        )}
      </Panel>

      {form && (
        <Modal title={form.id ? `Edit ${form.name}` : "Add shift"} onClose={() => setForm(null)} footer={<><button className="btn" onClick={() => setForm(null)}>Cancel</button><Button className="btn primary" onClick={() => saveShift()}>Save shift</Button></>}>
          {formError && <Banner tone="error">{formError.message}</Banner>}
          <div className="formgrid">
            <Field label="Name" required error={formError?.errors.name?.[0]}><input className="input" value={form.name} onChange={(event) => setForm({ ...form, name: event.target.value })} placeholder="e.g. Morning" /></Field>
            <Field label="Colour" error={formError?.errors.color?.[0]}>
              <div className="preset-row">{PALETTE.map((color) => <button key={color} type="button" aria-label={`Colour ${color}`} className={`btn${form.color === color ? " on" : ""}`} style={{ width: 34, padding: 8 }} onClick={() => setForm({ ...form, color })}><i style={{ display: "block", width: 14, height: 14, borderRadius: 4, background: color }} /></button>)}</div>
            </Field>
            <Field label="Starts" required error={formError?.errors.start_time?.[0]}><input className="input" type="time" value={form.start_time} onChange={(event) => setForm({ ...form, start_time: event.target.value })} /></Field>
            <Field label="Ends" required hint="Earlier than the start means the shift runs past midnight; it belongs to the day it starts." error={formError?.errors.end_time?.[0]}><input className="input" type="time" value={form.end_time} onChange={(event) => setForm({ ...form, end_time: event.target.value })} /></Field>
            <Field label="Break (minutes)" hint={form.start_time && form.end_time ? `Shift ${duration(lengthMinutes(form.start_time, form.end_time))}, working time ${duration(Math.max(0, lengthMinutes(form.start_time, form.end_time) - (Number(form.break_minutes) || 0)))}.` : undefined} error={formError?.errors.break_minutes?.[0]}>
              <input className="input" type="number" min={0} max={240} value={form.break_minutes} onChange={(event) => setForm({ ...form, break_minutes: Number(event.target.value) })} />
            </Field>
            <Field label="Late after (grace minutes)" hint="With a 09:00 start and 10 minutes, 09:10 is on time and 09:11 is late." error={formError?.errors.late_grace_minutes?.[0]}>
              <input className="input" type="number" min={0} max={240} value={form.late_grace_minutes} onChange={(event) => setForm({ ...form, late_grace_minutes: Number(event.target.value) })} />
            </Field>
            <Field label="Leaving early grace (minutes)" hint="Leaving up to this many minutes before the end is not marked as leaving early." error={formError?.errors.early_leave_grace_minutes?.[0]}>
              <input className="input" type="number" min={0} max={240} value={form.early_leave_grace_minutes} onChange={(event) => setForm({ ...form, early_leave_grace_minutes: Number(event.target.value) })} />
            </Field>
            {form.id && (
              <Field label="Apply time and rule changes from" hint="Days before this keep the old times. Choosing a past date judges those days again." error={formError?.errors.effective_from?.[0]}>
                <input className="input" type="date" value={form.effective_from} onChange={(event) => setForm({ ...form, effective_from: event.target.value })} />
              </Field>
            )}
            <label className="checkrow field full">
              <input type="checkbox" checked={form.follows_daylight_saving} onChange={(event) => setForm({ ...form, follows_daylight_saving: event.target.checked })} />
              <span><strong>Follow daylight saving</strong><span className="tiny" style={{ display: "block" }}>Most companies leave this on: 09:00 stays 09:00 on the local clock all year. Turn it off only if the shift is tied to standard (winter) time — then in summer it starts an hour later on the local clock (for example, fixed handovers with another country).</span></span>
            </label>
            <label className="checkrow field full">
              <input type="checkbox" checked={form.is_default} onChange={(event) => setForm({ ...form, is_default: event.target.checked })} />
              <span><strong>Default shift</strong><span className="tiny" style={{ display: "block" }}>Applies to everyone without a fixed shift or rotation. Only one shift is the default.</span></span>
            </label>
          </div>
        </Modal>
      )}

      {rotationForm && (
        <Modal title={rotationForm.id ? `Edit ${rotationForm.name}` : "Add rotation"} onClose={() => setRotationForm(null)} footer={<><button className="btn" onClick={() => setRotationForm(null)}>Cancel</button><Button className="btn primary" onClick={() => saveRotation()}>Save rotation</Button></>}>
          {formError && <Banner tone="error">{formError.message}</Banner>}
          <div className="formgrid">
            <Field label="Name" required full error={formError?.errors.name?.[0]}><input className="input" value={rotationForm.name} onChange={(event) => setRotationForm({ ...rotationForm, name: event.target.value })} placeholder="e.g. Early / Late weekly" /></Field>
          </div>
          <div className="chain-steps" style={{ margin: "12px 0" }}>
            {rotationForm.pattern.map((part, index) => (
              <div className="chain-step" key={index}>
                <span className="num">{index + 1}</span>
                <select aria-label={`Part ${index + 1} shift`} value={part.work_shift_id ?? ""} onChange={(event) => setRotationForm({ ...rotationForm, pattern: rotationForm.pattern.map((item, i) => i === index ? { ...item, work_shift_id: event.target.value || null } : item) })}>
                  {activeShifts.map((shift) => <option key={shift.id} value={shift.id}>{shift.name} ({shift.start_time}–{shift.end_time})</option>)}
                  <option value="">Day off</option>
                </select>
                <input className="input" type="number" min={1} max={60} style={{ width: 80 }} aria-label={`Part ${index + 1} days`} value={part.days} onChange={(event) => setRotationForm({ ...rotationForm, pattern: rotationForm.pattern.map((item, i) => i === index ? { ...item, days: Number(event.target.value) } : item) })} />
                <span className="tiny">days</span>
                {rotationForm.pattern.length > 2 && <button className="btn" type="button" onClick={() => setRotationForm({ ...rotationForm, pattern: rotationForm.pattern.filter((_, i) => i !== index) })}>Remove</button>}
              </div>
            ))}
          </div>
          {(formError?.errors.pattern?.[0] || Object.entries(formError?.errors ?? {}).find(([key]) => key.startsWith("pattern."))?.[1]?.[0]) && <Banner tone="error">{formError?.errors.pattern?.[0] ?? Object.entries(formError?.errors ?? {}).find(([key]) => key.startsWith("pattern."))?.[1]?.[0]}</Banner>}
          {rotationForm.pattern.length < 14 && <button className="btn" type="button" onClick={() => setRotationForm({ ...rotationForm, pattern: [...rotationForm.pattern, { work_shift_id: activeShifts[0]?.id ?? null, days: 7 }] })}>Add part</button>}
          <p className="tiny">Cycle: {rotationForm.pattern.reduce((sum, part) => sum + (Number(part.days) || 0), 0)} days, then it repeats. A rotation decides the person&apos;s days: its days off are off, and its shifts count as working days even on weekends. Holidays still apply.</p>
          {rotationForm.id && (
            <div className="formgrid">
              <Field label="New pattern applies from" hint={rotationForm.inUse ? "People on this rotation keep the old pattern before this date." : undefined} error={formError?.errors.effective_from?.[0]}>
                <input className="input" type="date" value={rotationForm.effective_from} onChange={(event) => setRotationForm({ ...rotationForm, effective_from: event.target.value })} />
              </Field>
            </div>
          )}
        </Modal>
      )}
    </div>
  );
}
