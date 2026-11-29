"use client";

import { useCallback, useEffect, useState } from "react";
import { ApprovalDetail } from "@/components/approvals/ApprovalDetail";
import { Badge, Banner, Button, EmptyState, formatDate, Modal, Panel, SkeletonRows, Table } from "@/components/ui";
import { api, ApiError } from "@/lib/api";
import type { WorkShift } from "./attendance";
import { HoursChangeModal, ShiftChangeModal } from "./ChangeRequestForms";
import { ShiftChip } from "./ShiftChip";
import { addDays, isoDate, REQUEST_STATUS, SOURCE_LABEL, weekdayShort, type Assignment, type HoursChange, type ShiftChange } from "./shifts";

type Mine = {
  from: string;
  to: string;
  timezone: string;
  current: Assignment | null;
  working_hours_per_day: number;
  approvals: { shift_change: string; working_hours_change: string };
  days: { date: string; shift: WorkShift }[];
};

/** The employee's upcoming shifts, their requests, and the forms to ask for changes. */
export function MyShiftsTab() {
  const [from, setFrom] = useState(isoDate(new Date()));
  const [mine, setMine] = useState<Mine | null>(null);
  const [changes, setChanges] = useState<ShiftChange[] | null>(null);
  const [hoursChanges, setHoursChanges] = useState<HoursChange[] | null>(null);
  const [modal, setModal] = useState<"shift" | "hours" | null>(null);
  const [openApproval, setOpenApproval] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [error, setError] = useState<ApiError | null>(null);

  const load = useCallback(async () => {
    try {
      const [shifts, shiftRequests, hoursRequests] = await Promise.all([
        api<Mine>("/me/shifts", { query: { from, to: addDays(from, 13) } }),
        api<{ data: ShiftChange[] }>("/me/shift-changes"),
        api<{ data: HoursChange[] }>("/me/working-hours-changes"),
      ]);
      setMine(shifts);
      setChanges(shiftRequests.data);
      setHoursChanges(hoursRequests.data);
    } catch (caught) {
      setError(caught instanceof ApiError ? caught : new ApiError("Could not load your shifts.", 0));
    }
  }, [from]);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- load when the fortnight changes
    void load();
  }, [load]);

  async function act(path: string, message: string) {
    setError(null);
    try {
      await api(path, { method: "POST" });
      setNotice(message);
      await load();
    } catch (caught) {
      setError(caught instanceof ApiError ? caught : new ApiError("Could not update the request.", 0));
    }
  }

  function done(message: string) {
    setModal(null);
    setNotice(message);
    void load();
  }

  const today = isoDate(new Date());
  const current = mine?.current;

  return (
    <div className="stack">
      {notice && <Banner tone="success">{notice}</Banner>}
      {error && <Banner tone="error">{error.message}</Banner>}

      <Panel
        title="My shifts"
        subtitle={mine ? `${current ? (current.type === "rotation" ? `Rotation: ${current.rotation?.name}` : `Fixed shift: ${current.shift?.name}`) : "Your company's default shift"} · ${mine.working_hours_per_day} hours a day · times in ${mine.timezone}` : undefined}
        right={<div style={{ display: "flex", gap: 6 }}>
          <button className="btn" onClick={() => setFrom(addDays(from, -14))} aria-label="Previous two weeks">‹</button>
          <button className="btn" onClick={() => setFrom(today)}>Today</button>
          <button className="btn" onClick={() => setFrom(addDays(from, 14))} aria-label="Next two weeks">›</button>
          <button className="btn primary" onClick={() => setModal("shift")}>Request shift change</button>
          <button className="btn" onClick={() => setModal("hours")}>Request hours change</button>
        </div>}
        bodyless
      >
        <Table headers={["Date", "Shift", "Times", "From"]}>
          {!mine && <SkeletonRows rows={7} cols={4} person={false} />}
          {mine?.days.map((day) => (
            <tr key={day.date} style={day.date === today ? { background: "var(--soft)" } : undefined}>
              <td><strong>{weekdayShort(day.date)}</strong> {formatDate(day.date)}{day.date === today && <span className="tiny"> · today</span>}</td>
              <td><ShiftChip shift={day.shift} compact /></td>
              <td>{day.shift && !day.shift.off ? <>{day.shift.local_start}–{day.shift.local_end}{day.shift.local_start !== day.shift.start && <span className="tiny" title="This shift stays on standard time"> (standard time {day.shift.start}–{day.shift.end})</span>}</> : "—"}</td>
              <td className="tiny">{day.shift ? (day.shift.off ? `Day off · ${day.shift.rotation}` : `${SOURCE_LABEL[day.shift.source ?? "default"]}${day.shift.rotation ? ` · ${day.shift.rotation}` : ""}`) : "No shift set"}</td>
            </tr>
          ))}
        </Table>
        {mine && mine.days.every((day) => !day.shift) && <EmptyState icon="◷" title="No shift set">Your company has not set shifts for you. Short days are still measured against your daily hours.</EmptyState>}
      </Panel>

      <Panel title="My shift change requests" bodyless>
        {changes && changes.length === 0 ? <EmptyState icon="⇄" title="You have not asked for any shift changes" /> : (
          <Table headers={["Days", "Shift", "Reason", "Status", ""]}>
            {!changes && <SkeletonRows rows={2} cols={5} person={false} />}
            {changes?.map((change) => (
              <tr key={change.id}>
                <td>{change.start_date === change.end_date ? formatDate(change.start_date) : `${formatDate(change.start_date)} – ${formatDate(change.end_date)}`}{change.employee.full_name && change.requested_by && <div className="tiny">Asked by {change.requested_by}</div>}</td>
                <td>{change.shift ? `${change.shift.name} ${change.shift.start}–${change.shift.end}` : "—"}</td>
                <td className="muted" style={{ whiteSpace: "normal", maxWidth: 260 }}>{change.reason}</td>
                <td><Badge tone={REQUEST_STATUS[change.status].tone} label={REQUEST_STATUS[change.status].label} /></td>
                <td style={{ textAlign: "right", whiteSpace: "nowrap" }}>
                  {change.approval_request_id && <button className="btn" onClick={() => setOpenApproval(change.approval_request_id)}>Details</button>}{" "}
                  {(change.status === "pending" || change.status === "info_requested") && <Button className="btn" onClick={() => act(`/shift-changes/${change.id}/cancel`, "Request cancelled.")}>Cancel</Button>}
                  {change.can_withdraw && <Button className="btn" onClick={() => act(`/shift-changes/${change.id}/withdraw`, "Shift change withdrawn. Days that had started keep it.")}>Withdraw</Button>}
                </td>
              </tr>
            ))}
          </Table>
        )}
      </Panel>

      <Panel title="My working hours requests" bodyless>
        {hoursChanges && hoursChanges.length === 0 ? <EmptyState icon="⏱" title="You have not asked to change your hours" /> : (
          <Table headers={["From", "Hours per day", "Reason", "Status", ""]}>
            {!hoursChanges && <SkeletonRows rows={1} cols={5} person={false} />}
            {hoursChanges?.map((change) => (
              <tr key={change.id}>
                <td>{formatDate(change.effective_from)}{change.applied_from && change.applied_from !== change.effective_from && <div className="tiny">Started {formatDate(change.applied_from)} (approved later)</div>}</td>
                <td>{change.current_hours} → <strong>{change.requested_hours}</strong></td>
                <td className="muted" style={{ whiteSpace: "normal", maxWidth: 260 }}>{change.reason}</td>
                <td><Badge tone={REQUEST_STATUS[change.status].tone} label={REQUEST_STATUS[change.status].label} /></td>
                <td style={{ textAlign: "right" }}>{(change.status === "pending" || change.status === "info_requested") && <Button className="btn" onClick={() => act(`/working-hours-changes/${change.id}/cancel`, "Request cancelled.")}>Cancel</Button>}</td>
              </tr>
            ))}
          </Table>
        )}
      </Panel>

      {modal === "shift" && <ShiftChangeModal person={null} approval={mine?.approvals.shift_change} onClose={() => setModal(null)} onDone={done} />}
      {modal === "hours" && <HoursChangeModal person={null} currentHours={mine?.working_hours_per_day} approval={mine?.approvals.working_hours_change} onClose={() => setModal(null)} onDone={done} />}
      {openApproval && <Modal title="Shift change request" onClose={() => setOpenApproval(null)}><ApprovalDetail id={openApproval} onChanged={() => void load()} /></Modal>}
    </div>
  );
}
