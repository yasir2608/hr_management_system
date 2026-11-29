"use client";

import { useCallback, useEffect, useState } from "react";
import { ApprovalDetail } from "@/components/approvals/ApprovalDetail";
import { Badge, Banner, Button, EmptyState, Field, formatDate, Modal, Panel, SkeletonRows, Table } from "@/components/ui";
import { api, ApiError } from "@/lib/api";
import { useAuth } from "@/lib/auth";
import { HoursChangeModal, ShiftChangeModal } from "./ChangeRequestForms";
import { ShiftChip } from "./ShiftChip";
import { addDays, dayOfMonth, isoDate, mondayOf, REQUEST_STATUS, weekdayShort, type Assignment, type Rotation, type ScheduleRow, type ShiftChange, type ShiftDef } from "./shifts";

type Schedule = { from: string; to: string; can_manage: boolean; data: ScheduleRow[] };
type Person = { id: string; full_name: string };
type Preview = { starts_in_past: boolean; employees: { employee: Person; overlaps: Assignment[]; kept_shift_changes: Assignment[] }[] };

function asError(caught: unknown, fallback: string) {
  return caught instanceof ApiError ? caught : new ApiError(fallback, 0);
}

function assignmentLabel(assignment: Assignment) {
  const what = assignment.type === "rotation" ? `Rotation ${assignment.rotation?.name ?? ""}` : assignment.source === "request" ? `Approved change: ${assignment.shift?.name ?? ""}` : `Fixed ${assignment.shift?.name ?? ""}`;
  return `${what}, ${formatDate(assignment.start_date)}${assignment.end_date ? ` – ${formatDate(assignment.end_date)}` : " onwards"}`;
}

/** Who works which shift, day by day; planners assign shifts and rotations here. */
export function ScheduleTab() {
  const { can } = useAuth();
  const [from, setFrom] = useState(mondayOf(isoDate(new Date())));
  const [search, setSearch] = useState("");
  const [schedule, setSchedule] = useState<Schedule | null>(null);
  const [selected, setSelected] = useState<string[]>([]);
  const [assigning, setAssigning] = useState(false);
  const [person, setPerson] = useState<ScheduleRow | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [error, setError] = useState<ApiError | null>(null);
  const to = addDays(from, 13);
  const today = isoDate(new Date());

  const load = useCallback(async () => {
    try {
      setSchedule(await api<Schedule>("/attendance/schedule", { query: { from, to, search } }));
    } catch (caught) {
      setError(asError(caught, "Could not load the schedule."));
    }
  }, [from, to, search]);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- load when the period or search changes
    void load();
  }, [load]);

  const dates = Array.from({ length: 14 }, (_, index) => addDays(from, index));
  const manageable = schedule?.data.filter((row) => row.can_manage) ?? [];
  const allSelected = manageable.length > 0 && manageable.every((row) => selected.includes(row.employee.id));

  return (
    <div className="stack">
      {notice && <Banner tone="success">{notice}</Banner>}
      {error && <Banner tone="error">{error.message}</Banner>}

      <Panel
        title="Schedule"
        subtitle={`${formatDate(from)} – ${formatDate(to)} · approved changes have a dashed outline; amber "No shift" marks a gap on a working day.`}
        right={<div style={{ display: "flex", gap: 6, flexWrap: "wrap" }}>
          <input className="input" style={{ width: 180 }} placeholder="Search people" value={search} onChange={(event) => setSearch(event.target.value)} aria-label="Search people" />
          <button className="btn" onClick={() => setFrom(addDays(from, -7))} aria-label="Previous week">‹</button>
          <button className="btn" onClick={() => setFrom(mondayOf(today))}>This week</button>
          <button className="btn" onClick={() => setFrom(addDays(from, 7))} aria-label="Next week">›</button>
          {schedule?.can_manage && <button className="btn primary" disabled={selected.length === 0} onClick={() => setAssigning(true)}>Assign shift{selected.length > 0 ? ` (${selected.length})` : ""}</button>}
        </div>}
        bodyless
      >
        {schedule && schedule.data.length === 0 ? <EmptyState icon="◷" title="Nobody in your view" /> : (
          <div className="schedule-wrap">
            <table className="schedule-grid">
              <thead>
                <tr>
                  <th>
                    {schedule?.can_manage && <input type="checkbox" aria-label="Select everyone" checked={allSelected} onChange={(event) => setSelected(event.target.checked ? manageable.map((row) => row.employee.id) : [])} />} Person
                  </th>
                  {dates.map((date) => {
                    const weekday = new Date(`${date}T12:00:00`).getDay();
                    return <th key={date} className={`day${weekday === 0 || weekday === 6 ? " weekend" : ""}${date === today ? " today" : ""}`}>{weekdayShort(date)} {dayOfMonth(date)}</th>;
                  })}
                </tr>
              </thead>
              <tbody>
                {!schedule && <SkeletonRows rows={4} cols={15} />}
                {schedule?.data.map((row) => (
                  <tr key={row.employee.id}>
                    <td className="person">
                      <label style={{ display: "flex", gap: 8, alignItems: "flex-start" }}>
                        {schedule.can_manage && <input type="checkbox" disabled={!row.can_manage} aria-label={`Select ${row.employee.full_name}`} checked={selected.includes(row.employee.id)} onChange={(event) => setSelected(event.target.checked ? [...selected, row.employee.id] : selected.filter((id) => id !== row.employee.id))} />}
                        <span>
                          <button className="linkbtn" style={{ background: "none", border: 0, padding: 0, color: "var(--blue)", fontWeight: 650, cursor: "pointer" }} onClick={() => setPerson(row)}>{row.employee.full_name}</button>
                          <span className="tiny" style={{ display: "block" }}>
                            {row.current ? (row.current.type === "rotation" ? `Rotation · ${row.current.rotation?.name}` : `Fixed · ${row.current.shift?.name}`) : "Default shift"} · {row.employee.working_hours_per_day} h/day
                            {row.hours_mismatch && <span title="Today's shift length minus break differs from this person's daily hours" style={{ color: "var(--amber)" }}> · hours differ</span>}
                          </span>
                        </span>
                      </label>
                    </td>
                    {row.days.map((day) => {
                      const weekday = new Date(`${day.date}T12:00:00`).getDay();
                      const weekend = weekday === 0 || weekday === 6;
                      return <td key={day.date} className={`${weekend ? "weekend" : ""}${!day.shift && !weekend ? " gap" : ""}`}><ShiftChip shift={day.shift} compact /></td>;
                    })}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Panel>

      <TeamRequests />

      {assigning && schedule && (
        <AssignModal
          people={schedule.data.filter((row) => selected.includes(row.employee.id)).map((row) => row.employee)}
          onClose={() => setAssigning(false)}
          onDone={(message) => { setAssigning(false); setSelected([]); setNotice(message); void load(); }}
        />
      )}
      {person && (
        <PersonModal
          row={person}
          canRequest={can("attendance.view", "attendance.manage")}
          onClose={() => setPerson(null)}
          onChanged={(message) => { setNotice(message); void load(); }}
        />
      )}
    </div>
  );
}

/** Give the chosen people a fixed shift or a rotation, after showing what it would replace. */
function AssignModal({ people, onClose, onDone }: { people: Person[]; onClose: () => void; onDone: (message: string) => void }) {
  const today = isoDate(new Date());
  const [shifts, setShifts] = useState<ShiftDef[]>([]);
  const [rotations, setRotations] = useState<Rotation[]>([]);
  const [form, setForm] = useState({ type: "fixed" as "fixed" | "rotation", work_shift_id: "", shift_rotation_id: "", start_date: today, end_date: "", rotation_start_date: "" });
  const [preview, setPreview] = useState<Preview | null>(null);
  const [replace, setReplace] = useState(true);
  const [removeChanges, setRemoveChanges] = useState(false);
  const [error, setError] = useState<ApiError | null>(null);

  useEffect(() => {
    Promise.all([api<{ data: ShiftDef[] }>("/attendance/shifts"), api<{ data: Rotation[] }>("/attendance/rotations")]).then(([shiftResult, rotationResult]) => {
      setShifts(shiftResult.data);
      setRotations(rotationResult.data);
      setForm((value) => ({ ...value, work_shift_id: shiftResult.data[0]?.id ?? "", shift_rotation_id: rotationResult.data[0]?.id ?? "" }));
    }).catch(() => undefined);
  }, []);

  const body = () => ({
    employee_ids: people.map((item) => item.id), type: form.type,
    work_shift_id: form.type === "fixed" ? form.work_shift_id : null,
    shift_rotation_id: form.type === "rotation" ? form.shift_rotation_id : null,
    start_date: form.start_date, end_date: form.end_date || null,
    rotation_start_date: form.type === "rotation" ? (form.rotation_start_date || null) : null,
  });

  async function check() {
    setError(null);
    try {
      setPreview(await api<Preview>("/attendance/shift-assignments/preview", { body: body() }));
    } catch (caught) {
      setError(asError(caught, "Could not check the assignment."));
    }
  }

  async function save() {
    setError(null);
    try {
      const result = await api<{ message: string }>("/attendance/shift-assignments", { body: { ...body(), replace, remove_shift_changes: removeChanges } });
      onDone(result.message);
    } catch (caught) {
      setError(asError(caught, "Could not assign."));
      setPreview(null);
    }
  }

  const overlaps = preview?.employees.filter((row) => row.overlaps.length > 0) ?? [];
  const kept = preview?.employees.filter((row) => row.kept_shift_changes.length > 0) ?? [];

  return (
    <Modal
      title={`Assign a shift to ${people.length === 1 ? people[0].full_name : `${people.length} people`}`}
      onClose={onClose}
      footer={<><button className="btn" onClick={preview ? () => setPreview(null) : onClose}>{preview ? "Back" : "Cancel"}</button>{preview ? <Button className="btn primary" onClick={() => save()}>Save</Button> : <Button className="btn primary" onClick={() => check()}>Continue</Button>}</>}
    >
      {error && <Banner tone="error">{error.message}</Banner>}
      {!preview ? (
        <div className="formgrid">
          <Field label="Works" full>
            <div className="preset-row">
              <button type="button" className={`btn${form.type === "fixed" ? " on" : ""}`} onClick={() => setForm({ ...form, type: "fixed" })}>A fixed shift</button>
              <button type="button" className={`btn${form.type === "rotation" ? " on" : ""}`} onClick={() => setForm({ ...form, type: "rotation" })} disabled={rotations.length === 0} title={rotations.length === 0 ? "Add a rotation on the Shifts & rotations tab first" : undefined}>A rotation</button>
            </div>
          </Field>
          {form.type === "fixed" ? (
            <Field label="Shift" required full error={error?.errors.work_shift_id?.[0]}>
              <select value={form.work_shift_id} onChange={(event) => setForm({ ...form, work_shift_id: event.target.value })}>{shifts.map((shift) => <option key={shift.id} value={shift.id}>{shift.name} ({shift.start_time}–{shift.end_time})</option>)}</select>
            </Field>
          ) : (
            <Field label="Rotation" required full error={error?.errors.shift_rotation_id?.[0]}>
              <select value={form.shift_rotation_id} onChange={(event) => setForm({ ...form, shift_rotation_id: event.target.value })}>{rotations.map((rotation) => <option key={rotation.id} value={rotation.id}>{rotation.name} ({rotation.cycle_days}-day cycle)</option>)}</select>
            </Field>
          )}
          <Field label="From" required error={error?.errors.start_date?.[0]}><input className="input" type="date" value={form.start_date} onChange={(event) => setForm({ ...form, start_date: event.target.value })} /></Field>
          <Field label="Until" optional hint="Leave empty to keep it until changed." error={error?.errors.end_date?.[0]}><input className="input" type="date" min={form.start_date} value={form.end_date} onChange={(event) => setForm({ ...form, end_date: event.target.value })} /></Field>
          {form.type === "rotation" && (
            <Field label="Count the cycle from" optional hint="Give a team the same date to keep them in step, or different dates to stagger them. Empty = the From date." full>
              <input className="input" type="date" value={form.rotation_start_date} onChange={(event) => setForm({ ...form, rotation_start_date: event.target.value })} />
            </Field>
          )}
          {error?.errors.employee_ids?.[0] && <div className="full"><Banner tone="error">{error.errors.employee_ids[0]}</Banner></div>}
        </div>
      ) : (
        <div className="stack">
          {preview.starts_in_past && <Banner tone="info">This starts in the past ({formatDate(form.start_date)}). Those days will be judged again against the new shift.</Banner>}
          {overlaps.length === 0 && kept.length === 0 && <p>Nothing else is planned for {people.length === 1 ? "this person" : "these people"} in this period.</p>}
          {overlaps.length > 0 && (
            <div>
              <strong>Already planned</strong>
              <ul className="tiny">{overlaps.map((row) => <li key={row.employee.id}>{row.employee.full_name}: {row.overlaps.map(assignmentLabel).join("; ")}</li>)}</ul>
              <label className="checkrow"><input type="checkbox" checked={replace} onChange={(event) => setReplace(event.target.checked)} /> Replace: end these the day before (they carry on after a dated assignment)</label>
            </div>
          )}
          {kept.length > 0 && (
            <div>
              <strong>Approved shift changes in this period stay in place</strong>
              <ul className="tiny">{kept.map((row) => <li key={row.employee.id}>{row.employee.full_name}: {row.kept_shift_changes.map(assignmentLabel).join("; ")}</li>)}</ul>
              <label className="checkrow"><input type="checkbox" checked={removeChanges} onChange={(event) => setRemoveChanges(event.target.checked)} /> Remove them too (the requests are marked withdrawn)</label>
            </div>
          )}
        </div>
      )}
    </Modal>
  );
}

/** One person's assignments (end or remove them) and requests made for them. */
function PersonModal({ row, canRequest, onClose, onChanged }: { row: ScheduleRow; canRequest: boolean; onClose: () => void; onChanged: (message: string) => void }) {
  const [assignments, setAssignments] = useState<Assignment[] | null>(null);
  const [canManage, setCanManage] = useState(false);
  const [ending, setEnding] = useState<{ id: string; end_date: string } | null>(null);
  const [request, setRequest] = useState<"shift" | "hours" | null>(null);
  const [error, setError] = useState<ApiError | null>(null);

  const load = useCallback(async () => {
    const result = await api<{ data: Assignment[]; can_manage: boolean }>("/attendance/shift-assignments", { query: { employee_id: row.employee.id } });
    setAssignments(result.data);
    setCanManage(result.can_manage);
  }, [row.employee.id]);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- load when opened
    void load();
  }, [load]);

  async function end() {
    if (!ending) return;
    setError(null);
    try {
      const result = await api<{ message: string }>(`/attendance/shift-assignments/${ending.id}`, { method: "PATCH", body: { end_date: ending.end_date } });
      setEnding(null);
      onChanged(result.message);
      await load();
    } catch (caught) {
      setError(asError(caught, "Could not end the assignment."));
    }
  }

  async function remove(id: string) {
    setError(null);
    try {
      const result = await api<{ message: string }>(`/attendance/shift-assignments/${id}`, { method: "DELETE" });
      onChanged(result.message);
      await load();
    } catch (caught) {
      setError(asError(caught, "Could not remove the assignment."));
    }
  }

  if (request === "shift") {
    return <ShiftChangeModal person={row.employee} onClose={() => setRequest(null)} onDone={(message) => { setRequest(null); onChanged(message); onClose(); }} />;
  }
  if (request === "hours") {
    return <HoursChangeModal person={row.employee} currentHours={row.employee.working_hours_per_day} onClose={() => setRequest(null)} onDone={(message) => { setRequest(null); onChanged(message); onClose(); }} />;
  }

  return (
    <Modal title={row.employee.full_name} onClose={onClose} footer={canRequest ? <><button className="btn" onClick={() => setRequest("hours")}>Request hours change</button><button className="btn primary" onClick={() => setRequest("shift")}>Request shift change</button></> : undefined}>
      {error && <Banner tone="error">{error.message}</Banner>}
      <p className="tiny">{row.employee.job_title ?? ""} · {row.employee.working_hours_per_day} hours a day{row.hours_mismatch ? " · today's shift working time differs from these hours" : ""}</p>
      {assignments && assignments.length === 0 ? <EmptyState icon="◷" title="No assignments">This person works the company&apos;s default shift.</EmptyState> : (
        <Table headers={["Assignment", ""]}>
          {!assignments && <SkeletonRows rows={2} cols={2} person={false} />}
          {assignments?.map((assignment) => (
            <tr key={assignment.id}>
              <td style={{ whiteSpace: "normal" }}>{assignmentLabel(assignment)}{assignment.rotation_start_date && assignment.type === "rotation" && <div className="tiny">Cycle counted from {formatDate(assignment.rotation_start_date)}</div>}</td>
              <td style={{ textAlign: "right", whiteSpace: "nowrap" }}>
                {canManage && assignment.source === "manual" && (assignment.started
                  ? <button className="btn" onClick={() => setEnding({ id: assignment.id, end_date: assignment.end_date ?? isoDate(new Date()) })}>End</button>
                  : <Button className="btn" onClick={() => remove(assignment.id)}>Remove</Button>)}
              </td>
            </tr>
          ))}
        </Table>
      )}
      {ending && (
        <div className="formgrid" style={{ marginTop: 12 }}>
          <Field label="Last day of this assignment" error={error?.errors.end_date?.[0]} hint="It stays in history up to this day."><input className="input" type="date" value={ending.end_date} onChange={(event) => setEnding({ ...ending, end_date: event.target.value })} /></Field>
          <div style={{ alignSelf: "end", display: "flex", gap: 6 }}><button className="btn" onClick={() => setEnding(null)}>Cancel</button><Button className="btn primary" onClick={() => end()}>End assignment</Button></div>
        </div>
      )}
    </Modal>
  );
}

/** Shift change requests of the people in the viewer's attendance view. */
function TeamRequests() {
  const { can } = useAuth();
  const [status, setStatus] = useState("pending,info_requested");
  const [changes, setChanges] = useState<ShiftChange[] | null>(null);
  const [open, setOpen] = useState<string | null>(null);

  const load = useCallback(async () => {
    setChanges((await api<{ data: ShiftChange[] }>("/attendance/shift-changes", { query: { status } })).data);
  }, [status]);

  useEffect(() => {
    if (!can("attendance.view", "attendance.manage")) return;
    // eslint-disable-next-line react-hooks/set-state-in-effect -- load when the filter changes
    void load();
  }, [load, can]);

  if (!can("attendance.view", "attendance.manage")) return null;

  return (
    <Panel
      title="Team shift change requests"
      subtitle="Decide them in Approvals when you are the approver."
      right={<select style={{ width: 170 }} value={status} onChange={(event) => setStatus(event.target.value)} aria-label="Status"><option value="pending,info_requested">Open</option><option value="approved">Approved</option><option value="declined,cancelled,withdrawn">Closed</option><option value="all">All</option></select>}
      bodyless
    >
      {changes && changes.length === 0 ? <EmptyState icon="⇄" title="No requests here" /> : (
        <Table headers={["Person", "Days", "Shift", "Status", ""]}>
          {!changes && <SkeletonRows rows={2} cols={5} />}
          {changes?.map((change) => (
            <tr key={change.id}>
              <td><strong>{change.employee.full_name}</strong>{change.requested_by && <div className="tiny">Asked by {change.requested_by}</div>}</td>
              <td>{change.start_date === change.end_date ? formatDate(change.start_date) : `${formatDate(change.start_date)} – ${formatDate(change.end_date)}`}</td>
              <td>{change.shift ? `${change.shift.name} ${change.shift.start}–${change.shift.end}` : "—"}</td>
              <td><Badge tone={REQUEST_STATUS[change.status].tone} label={REQUEST_STATUS[change.status].label} /></td>
              <td style={{ textAlign: "right" }}>{change.approval_request_id && <button className="btn" onClick={() => setOpen(change.approval_request_id)}>Details</button>}</td>
            </tr>
          ))}
        </Table>
      )}
      {open && <Modal title="Shift change request" onClose={() => setOpen(null)}><ApprovalDetail id={open} onChanged={() => void load()} /></Modal>}
    </Panel>
  );
}
