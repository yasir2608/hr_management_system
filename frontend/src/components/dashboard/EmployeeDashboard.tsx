"use client";

import Link from "next/link";
import { useCallback, useEffect, useState } from "react";
import { Badge, Banner, Panel, Stat, formatDate, humanize, initials, money, SkeletonPage, Button } from "@/components/ui";
import { api, ApiError } from "@/lib/api";
import { signed, type PayslipSummary } from "@/components/payroll/Payslip";
import { ClockOutConfirm } from "@/components/attendance/ClockOutConfirm";
import type { DayStatus, DayTag, WorkShift } from "@/components/attendance/attendance";

type Data = {
  employee: { id: string; name: string; job_title: string | null; work_country: string | null; status: string };
  leave: { leave_type_id: string; leave_type: string; available: number; taken: number; pending: number; entitlement: number }[] | null;
  attendance: {
    enabled: boolean; clocked_in: boolean; open_shift: { clock_in_local?: string; on_break?: boolean } | null; minutes_today: number; standard_hours_per_day: number;
    timezone: string; clocked_out_today: boolean; clocked_out_at_local: string | null; shift: WorkShift; multiple_clock_ins_allowed: boolean;
    today: { status: DayStatus; expected_minutes: number; short_by_minutes: number; tags: DayTag[] };
  } | null;
  next_payday: string | null;
  latest_payslip: PayslipSummary | null;
  requests: { id: string; leave_type: string | null; status: string; start_date: string; end_date: string; days: number }[];
  profile: { percent: number; missing: string[] };
};

const STATUS_TONE: Record<string, string> = { pending: "amber", info_requested: "amber", approved: "green", declined: "red" };

function hours(minutes: number) {
  return minutes < 60 ? `${minutes} min` : `${Math.floor(minutes / 60)} h ${minutes % 60} min`;
}

function requestDates(start: string, end: string) {
  return start === end ? formatDate(start) : `${formatDate(start)} – ${formatDate(end)}`;
}

const REQUEST_MARK: Record<string, string> = { approved: "✓", declined: "✕", cancelled: "✕" };

/** Requests shown in the small dashboard card; the rest are on the My leave tab. */
const REQUEST_ROWS = 3;

function isAnnual(name: string) {
  return /annual|vacation|holiday/i.test(name);
}

/** 12.5 → "12.5", 25 → "25" (balances can include half days). */
function formatDays(value: number | string) {
  return String(Number(value));
}

function days(value: number | string) {
  return `${formatDays(value)} day${Number(value) === 1 ? "" : "s"}`;
}

/** The employee's own requests live on the "My leave" tab ("Requests" is the approvers' queue). */
const MY_REQUESTS = "/leave?tab=mine";

/** The employee's own dashboard from the visual design ("My HR workspace"). */
export function EmployeeDashboard() {
  const [data, setData] = useState<Data | null | undefined>(undefined);
  const [notice, setNotice] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [clocking, setClocking] = useState(false);
  const [clockNow, setClockNow] = useState<number | null>(null);
  const [snapshotAt, setSnapshotAt] = useState<number | null>(null);
  const [confirmOut, setConfirmOut] = useState(false);

  const load = useCallback(() => {
    api<{ data: Data | null }>("/dashboard/me")
      .then((result) => {
        const syncedAt = Date.now();
        setData(result.data);
        setSnapshotAt(syncedAt);
        setClockNow(syncedAt);
        setError(null);
      })
      .catch((caught) => setError(caught instanceof ApiError ? caught.message : "We couldn’t load your dashboard."));
  }, []);

  useEffect(load, [load]);
  useEffect(() => {
    const timer = window.setInterval(() => setClockNow(Date.now()), 30_000);
    return () => window.clearInterval(timer);
  }, []);

  async function clock(direction: "in" | "out") {
    setError(null);
    setClocking(true);
    try {
      setNotice((await api<{ message: string }>(`/me/clock/${direction}`, { method: "POST", body: {} })).message);
      load();
    } catch (caught) {
      setError(caught instanceof ApiError ? caught.message : "Could not record that.");
    } finally {
      setClocking(false);
      setConfirmOut(false);
    }
  }

  async function toggleBreak() {
    if (!attendance?.open_shift) return;
    setError(null);
    setClocking(true);
    try {
      const action = attendance.open_shift.on_break ? "end" : "start";
      setNotice((await api<{ message: string }>(`/me/clock/break/${action}`, { method: "POST", body: {} })).message);
      load();
    } catch (caught) {
      setError(caught instanceof ApiError ? caught.message : "Could not update your break.");
    } finally {
      setClocking(false);
    }
  }

  if (data === undefined && error) {
    return <div className="employee-dashboard"><Banner tone="error">{error}</Banner><button className="btn" onClick={load}>Try again</button></div>;
  }
  if (data === undefined) return <SkeletonPage variant="dashboard" stats={4} head={false} label="Loading your dashboard" />;
  if (data === null) return null;
  // Annual leave first, then the rest in the order HR set them up.
  const leaveTypes = [...(data.leave ?? [])].sort((a, b) => Number(isAnnual(b.leave_type)) - Number(isAnnual(a.leave_type)));
  const attendance = data.attendance;
  // The committed time for today (halved by a half day of leave), else the daily hours.
  const shiftTargetMinutes = Math.max(60, attendance?.today?.expected_minutes || Math.round(Number(attendance?.standard_hours_per_day ?? 8) * 60));
  const liveMinutes = attendance?.clocked_in && !attendance.open_shift?.on_break && snapshotAt !== null && clockNow !== null
    ? Math.max(0, Math.floor((clockNow - snapshotAt) / 60_000))
    : 0;
  const shiftMinutes = Math.max(0, (attendance?.minutes_today ?? 0) + liveMinutes);
  const shiftProgress = Math.min(100, Math.round((shiftMinutes / shiftTargetMinutes) * 100));
  const shiftRemaining = Math.max(0, shiftTargetMinutes - shiftMinutes);

  return (
    <section className="employee-dashboard">
      {notice && <Banner tone="success">{notice}</Banner>}
      {error && <Banner tone="error">{error}</Banner>}
      <div className="grid stats employee-summary-grid">
        <section className="panel employee-action-card" aria-labelledby="employee-shift-title">
          <div className="employee-card-heading">
            <div><span className="employee-card-kicker">YOUR DAY</span><h2 id="employee-shift-title">Shift progress</h2></div>
          </div>
          <div className="employee-action-body employee-shift-body">
              <div className="employee-shift-meter" style={{ background: `conic-gradient(var(--blue) ${attendance?.enabled ? shiftProgress : 0}%, var(--track, #e5ebf4) 0)` }} role="progressbar" aria-label="Shift completion" aria-valuemin={0} aria-valuemax={100} aria-valuenow={attendance?.enabled ? shiftProgress : 0}>
                <div><strong>{attendance?.enabled ? `${shiftProgress}%` : "—"}</strong><small>of shift</small></div>
              </div>
              <div className="employee-shift-copy">
                <span className={`employee-shift-status${attendance?.clocked_in ? " is-active" : ""}`}><i />{!attendance?.enabled ? "Attendance unavailable" : attendance.open_shift?.on_break ? "You’re on a break" : attendance.clocked_in ? "You’re on the clock" : attendance.clocked_out_today ? (attendance.today?.status === "short" ? "Clocked out · short day" : "Clocked out for today") : "Ready to start?"}</span>
                <h3>{attendance?.enabled ? <>{hours(shiftMinutes)} <span>/ {hours(shiftTargetMinutes)}</span></> : "Your company hasn’t enabled clock in"}</h3>
                <p>{!attendance?.enabled ? "Ask your company administrator about attendance tracking." : attendance.clocked_out_today ? `Clocked out at ${attendance.clocked_out_at_local?.slice(11) ?? ""}. You can clock in again tomorrow.` : shiftRemaining > 0 ? `${hours(shiftRemaining)} left in your daily target` : "Daily target reached"}{attendance?.today?.tags?.includes("late") ? " · Marked late" : ""}{attendance?.today?.tags?.includes("left_early") ? " · Left early" : ""}</p>
                {attendance?.enabled && !attendance.clocked_out_today && <div className="employee-shift-actions">
                  <Button className={`btn ${attendance.clocked_in ? "" : "primary"}`} disabled={clocking} onClick={() => attendance.clocked_in ? setConfirmOut(true) : clock("in")}>{clocking ? "Saving…" : attendance.clocked_in ? "Clock out" : "Clock in"}<span aria-hidden="true">→</span></Button>
                  {attendance.clocked_in && <Button className="btn employee-break-button" disabled={clocking} onClick={() => toggleBreak()} aria-pressed={attendance.open_shift?.on_break ?? false}>
                    <svg aria-hidden="true" viewBox="0 0 16 16" fill="none"><path d={attendance.open_shift?.on_break ? "M5 3.5 12 8l-7 4.5v-9Z" : "M5 3.5v9M11 3.5v9"} stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" /></svg>{attendance.open_shift?.on_break ? "End break" : "Break"}
                  </Button>}
                </div>}
              </div>
          </div>
        </section>
        <section className="panel employee-action-card" aria-labelledby="employee-requests-title">
          <div className="employee-card-heading">
            <div><span className="employee-card-kicker">YOUR REQUESTS</span><h2 id="employee-requests-title">My requests</h2></div>
            {data.leave && <Link className="link" href={MY_REQUESTS}>View all</Link>}
          </div>
          <div className="employee-action-body employee-requests-body">
            {data.requests.length === 0 ? (
              <div className="employee-requests-empty">
                <span className="employee-request-mark" aria-hidden="true">＋</span>
                <span className="employee-request-copy"><b>No requests yet</b><small>Requests you submit appear here with their latest status.</small></span>
                {data.leave && <Link className="btn small primary" href={MY_REQUESTS}>Request leave <span aria-hidden="true">→</span></Link>}
              </div>
            ) : data.requests.slice(0, REQUEST_ROWS).map((request) => (
              <Link key={request.id} className="employee-request-row" href={MY_REQUESTS}>
                <span className="employee-request-mark" aria-hidden="true">{REQUEST_MARK[request.status] ?? "◷"}</span>
                <span className="employee-request-copy"><b>{request.leave_type ?? "Request"}</b><small>{requestDates(request.start_date, request.end_date)} · {days(request.days)}</small></span>
                <Badge tone={STATUS_TONE[request.status] ?? "gray"} label={humanize(request.status)} />
              </Link>
            ))}
          </div>
        </section>
        <Stat label="Next payday" icon="＄" value={data.next_payday ? formatDate(data.next_payday) : "—"} note={data.next_payday ? "Company pay schedule" : "Not set up yet"} />
        <Stat
          label="Latest payslip" icon="▤"
          value={data.latest_payslip ? (data.latest_payslip.kind === "adjustment" ? signed(data.latest_payslip.net_difference ?? "0", data.latest_payslip.currency) : money(data.latest_payslip.net_pay ?? "0", data.latest_payslip.currency)) : "—"}
          note={data.latest_payslip ? <Link className="link" href={`/me/payslips/${data.latest_payslip.id}`}>Paid {formatDate(data.latest_payslip.pay_date)} · view payslip</Link> : "Payslips appear here once payroll is approved"}
        />
      </div>
      <div className="grid two employee-lower-grid">
        <Panel title="Leave balances" subtitle="Days left for each type of leave your company offers." right={data.leave && <Link className="btn small primary" href={MY_REQUESTS}>Request leave</Link>}>
          {leaveTypes.length > 0 ? (
            // Every leave type HR has set up for this employee: days left and how much is used.
            <ul className="employee-leave-list">
              {leaveTypes.map((balance) => {
                const entitlement = Number(balance.entitlement);
                const used = entitlement > 0 ? Math.min(100, Math.round((Number(balance.taken) / entitlement) * 100)) : 0;
                return (
                  <li key={balance.leave_type_id}>
                    <div className="employee-leave-row">
                      <span className="employee-leave-name">{balance.leave_type}{balance.pending > 0 && <Badge tone="amber" label={`${days(balance.pending)} pending`} />}</span>
                      <span className="employee-leave-days"><b>{formatDays(balance.available)}</b>{entitlement > 0 ? ` of ${days(entitlement)} left` : ` ${Number(balance.available) === 1 ? "day" : "days"} left`}</span>
                    </div>
                    {entitlement > 0 && <div className="progress" role="progressbar" aria-label={`${balance.leave_type} used`} aria-valuemin={0} aria-valuemax={100} aria-valuenow={used}><span style={{ width: `${used}%` }} /></div>}
                    <span className="employee-leave-taken">{days(balance.taken)} taken this year</span>
                  </li>
                );
              })}
            </ul>
          ) : (
            <p className="muted">No leave types have been set up for you yet. Your HR team adds them in leave settings.</p>
          )}
        </Panel>
        <Panel title="Your profile" subtitle="Your information, in one place." right={<Link className="btn soft" href="/me">View profile</Link>}>
          <div className="employee-profile-summary">
            <div className="avatar employee-profile-avatar">{initials(data.employee.name)}</div>
            <div className="employee-profile-name"><b>{data.employee.name}</b><span>{data.employee.job_title ?? "Team member"}{data.employee.work_country ? ` · ${data.employee.work_country}` : ""}</span></div>
            <span className="employee-profile-percent">{data.profile.percent}%</span>
          </div>
          <div className="row employee-profile-progress-label"><span className="tiny">Profile completion</span><b>{data.profile.percent === 100 ? "All done" : `${data.profile.missing.length} detail${data.profile.missing.length === 1 ? "" : "s"} to add`}</b></div>
          <div className="progress employee-profile-progress" role="progressbar" aria-label="Profile completion" aria-valuemin={0} aria-valuemax={100} aria-valuenow={data.profile.percent}><span style={{ width: `${data.profile.percent}%` }} /></div>
          <div className="employee-profile-footer">
            <span>{data.profile.missing.length === 0 ? "Your profile is up to date." : `Still needed: ${data.profile.missing.slice(0, 3).join(", ")}${data.profile.missing.length > 3 ? ` and ${data.profile.missing.length - 3} more` : ""}.`}</span>
            <Link className="link" href="/me">{data.profile.percent === 100 ? "Review profile" : "Complete profile"} <span aria-hidden="true">→</span></Link>
          </div>
        </Panel>
      </div>
      {confirmOut && attendance && (
        <ClockOutConfirm
          workedMinutes={shiftMinutes}
          expectedMinutes={attendance.today?.expected_minutes ?? 0}
          shift={attendance.shift}
          timezone={attendance.timezone}
          multipleAllowed={attendance.multiple_clock_ins_allowed}
          onConfirm={() => clock("out")}
          onCancel={() => setConfirmOut(false)}
        />
      )}
    </section>
  );
}
