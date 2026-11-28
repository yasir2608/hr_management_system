"use client";

import Link from "next/link";
import { useCallback, useEffect, useRef, useState } from "react";
import { Badge, Banner, EmptyState, Panel, Stat, formatDate, humanize, initials, money } from "@/components/ui";
import { api, ApiError } from "@/lib/api";
import { signed, type PayslipSummary } from "@/components/payroll/Payslip";

type Data = {
  employee: { id: string; name: string; job_title: string | null; work_country: string | null; status: string };
  leave: { leave_type_id: string; leave_type: string; available: number; taken: number; pending: number; entitlement: number }[] | null;
  attendance: { enabled: boolean; clocked_in: boolean; open_shift: { clock_in_local?: string; on_break?: boolean } | null; minutes_today: number; standard_hours_per_day: number } | null;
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
  const [activeActionCard, setActiveActionCard] = useState(0);
  const actionCarouselRef = useRef<HTMLDivElement>(null);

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

  function showActionCard(index: number) {
    const track = actionCarouselRef.current;
    if (!track) return;
    const next = Math.max(0, Math.min(1, index));
    track.scrollTo({ left: next * track.clientWidth, behavior: "smooth" });
    setActiveActionCard(next);
  }

  function syncActionCard() {
    const track = actionCarouselRef.current;
    if (track?.clientWidth) setActiveActionCard(Math.round(track.scrollLeft / track.clientWidth));
  }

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
  if (data === undefined) return <div className="loadingpage" aria-live="polite">Loading your dashboard…</div>;
  if (data === null) return null;
  const annual = data.leave?.find((balance) => /annual|vacation|holiday/i.test(balance.leave_type));
  const attendance = data.attendance;
  const shiftTargetMinutes = Math.max(60, Math.round(Number(attendance?.standard_hours_per_day ?? 8) * 60));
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
        <section className="panel employee-action-carousel" role="region" aria-labelledby="employee-carousel-title" aria-roledescription="carousel">
          <div className="employee-carousel-heading">
            <div><span className="employee-carousel-kicker">YOUR DAY</span><h2 id="employee-carousel-title">{activeActionCard === 0 ? "Shift progress" : "Annual leave"}</h2></div>
            <div className="employee-carousel-controls">
              <button type="button" className="employee-carousel-arrow" onClick={() => showActionCard(activeActionCard - 1)} disabled={activeActionCard === 0} aria-label="Previous card">‹</button>
              <button type="button" className="employee-carousel-arrow" onClick={() => showActionCard(activeActionCard + 1)} disabled={activeActionCard === 1} aria-label="Next card">›</button>
            </div>
          </div>
          <div className="employee-carousel-track" ref={actionCarouselRef} onScroll={syncActionCard}>
            <article className="employee-action-slide employee-shift-slide" role="group" aria-roledescription="slide" aria-label="1 of 2: Shift progress">
              <div className="employee-shift-meter" style={{ background: `conic-gradient(var(--blue) ${attendance?.enabled ? shiftProgress : 0}%, var(--track, #e5ebf4) 0)` }} role="progressbar" aria-label="Shift completion" aria-valuemin={0} aria-valuemax={100} aria-valuenow={attendance?.enabled ? shiftProgress : 0}>
                <div><strong>{attendance?.enabled ? `${shiftProgress}%` : "—"}</strong><small>of shift</small></div>
              </div>
              <div className="employee-shift-copy">
                <span className={`employee-shift-status${attendance?.clocked_in ? " is-active" : ""}`}><i />{!attendance?.enabled ? "Attendance unavailable" : attendance.open_shift?.on_break ? "You’re on a break" : attendance.clocked_in ? "You’re on the clock" : shiftMinutes > 0 ? "Shift complete for now" : "Ready to start?"}</span>
                <h3>{attendance?.enabled ? <>{hours(shiftMinutes)} <span>/ {hours(shiftTargetMinutes)}</span></> : "Your company hasn’t enabled clock in"}</h3>
                <p>{!attendance?.enabled ? "Ask your company administrator about attendance tracking." : shiftRemaining > 0 ? `${hours(shiftRemaining)} left in your daily target` : "Daily target reached"}</p>
                {attendance?.enabled && <div className="employee-shift-actions">
                  <button className={`btn ${attendance.clocked_in ? "" : "primary"}`} disabled={clocking} onClick={() => void clock(attendance.clocked_in ? "out" : "in")}>{clocking ? "Saving…" : attendance.clocked_in ? "Clock out" : "Clock in"}<span aria-hidden="true">→</span></button>
                  {attendance.clocked_in && <button className="btn employee-break-button" disabled={clocking} onClick={() => void toggleBreak()} aria-pressed={attendance.open_shift?.on_break ?? false}>
                    <svg aria-hidden="true" viewBox="0 0 16 16" fill="none"><path d={attendance.open_shift?.on_break ? "M5 3.5 12 8l-7 4.5v-9Z" : "M5 3.5v9M11 3.5v9"} stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" /></svg>{attendance.open_shift?.on_break ? "End break" : "Break"}
                  </button>}
                </div>}
              </div>
            </article>
            <article className="employee-action-slide employee-leave-slide" role="group" aria-roledescription="slide" aria-label="2 of 2: Annual leave request">
              <div className="employee-leave-heading"><span className="employee-leave-icon" aria-hidden="true">✳</span><div><span className="employee-carousel-kicker">PLAN A BREAK</span><h3>Request annual leave</h3></div></div>
              {annual ? (
                <>
                  <div className="employee-leave-balance"><strong>{annual.available}</strong><span>days available</span></div>
                  <p>{annual.pending > 0 ? `${annual.pending} day${annual.pending === 1 ? "" : "s"} currently waiting for approval` : "Choose the dates that work for you."}</p>
                  <Link className="btn primary" href={MY_REQUESTS}>Start annual leave request <span aria-hidden="true">→</span></Link>
                </>
              ) : (
                <><p>Annual leave has not been set up for your profile yet.</p><Link className="btn" href={MY_REQUESTS}>View my leave</Link></>
              )}
            </article>
          </div>
          <div className="employee-carousel-dots" aria-label={`Card ${activeActionCard + 1} of 2`}>
            {[0, 1].map((index) => <button key={index} type="button" className={activeActionCard === index ? "active" : ""} onClick={() => showActionCard(index)} aria-label={`Show ${index === 0 ? "shift progress" : "annual leave request"}`} aria-current={activeActionCard === index ? "true" : undefined} />)}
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
        <Panel title="My requests" subtitle="Keep track of leave and other requests." right={data.leave && <Link className="btn soft" href={MY_REQUESTS}>View all</Link>}>
          {data.requests.length === 0 ? (
            <EmptyState
              icon="＋"
              title="No requests yet"
              action={data.leave ? <Link className="btn primary" href="/leave">Request leave</Link> : undefined}
            >
              Requests you submit will appear here, along with their latest status.
            </EmptyState>
          ) : data.requests.map((request) => (
            <Link key={request.id} className="employee-request-row" href={MY_REQUESTS}>
              <span className="employee-request-mark" aria-hidden="true">{REQUEST_MARK[request.status] ?? "◷"}</span>
              <span className="employee-request-copy"><b>{request.leave_type ?? "Request"}</b><small>{requestDates(request.start_date, request.end_date)} · {request.days} day{request.days === 1 ? "" : "s"}</small></span>
              <Badge tone={STATUS_TONE[request.status] ?? "gray"} label={humanize(request.status)} />
              <span className="employee-request-arrow" aria-hidden="true">›</span>
            </Link>
          ))}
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
    </section>
  );
}
