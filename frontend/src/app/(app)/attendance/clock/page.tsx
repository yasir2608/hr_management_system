"use client";

import { useCallback, useEffect, useState } from "react";
import { Guard } from "@/components/Guard";
import { Badge, Banner, EmptyState, Field, PageHead, Panel, SkeletonPage, Button } from "@/components/ui";
import { api, ApiError } from "@/lib/api";
import { ClockOutConfirm } from "@/components/attendance/ClockOutConfirm";
import { DayBadges } from "@/components/attendance/MonthView";
import { shiftLabel, type Day, type WorkShift } from "@/components/attendance/attendance";

type Shift = { id: string; clock_in_local: string; clock_out_local: string | null; minutes: number; note: string | null };
type Status = {
  enabled: boolean; timezone: string; local_time: string; clocked_in: boolean; open_shift: Shift | null; minutes_today: number;
  restriction?: { type: "none" | "network" | "location"; message: string | null };
  clocked_out_today: boolean; clocked_out_at_local: string | null; can_clock_in: boolean; shift: WorkShift; multiple_clock_ins_allowed: boolean;
  today_shifts: Shift[];
  today: Omit<Day, "shifts" | "is_working_day"> & { is_working_day: boolean };
};

/** Asks the browser for the current position (only when the company limits clocking to a location). */
function currentPosition(): Promise<{ latitude: number; longitude: number } | null> {
  return new Promise((resolve) => {
    if (!navigator.geolocation) return resolve(null);
    navigator.geolocation.getCurrentPosition(
      (position) => resolve({ latitude: position.coords.latitude, longitude: position.coords.longitude }),
      () => resolve(null),
      { enableHighAccuracy: true, timeout: 10000 },
    );
  });
}

function hours(minutes: number) {
  return `${Math.floor(minutes / 60)}h ${String(minutes % 60).padStart(2, "0")}m`;
}

function ClockPage() {
  const [status, setStatus] = useState<Status | null>(null);
  const [problem, setProblem] = useState<string | null>(null);
  const [now, setNow] = useState<Date>(new Date());
  const [note, setNote] = useState("");
  const [confirmation, setConfirmation] = useState<{ tone: "success" | "error" | "info"; text: string } | null>(null);
  const [busy, setBusy] = useState(false);
  const [confirmOut, setConfirmOut] = useState(false);

  const load = useCallback(() => {
    api<Status>("/me/clock").then(setStatus).catch((caught) => setProblem(caught instanceof ApiError ? caught.message : "Could not load."));
  }, []);

  useEffect(load, [load]);

  useEffect(() => {
    const timer = window.setInterval(() => setNow(new Date()), 15000);
    return () => window.clearInterval(timer);
  }, []);

  async function press(action: "in" | "out") {
    setBusy(true);
    try {
      const position = status?.restriction?.type === "location" ? await currentPosition() : null;
      const result = await api<Status & { message: string }>(`/me/clock/${action}`, { body: { note: note || null, ...(position ?? {}) } });
      setStatus(result);
      setConfirmation({ tone: "success", text: result.message });
      setNote("");
    } catch (caught) {
      // A second clock-in is not an error to fear: show where the person stands.
      const alreadyIn = caught instanceof ApiError && (caught.code === "ALREADY_CLOCKED_IN" || caught.code === "ALREADY_CLOCKED_OUT");
      setConfirmation({ tone: alreadyIn ? "info" : "error", text: caught instanceof ApiError ? caught.message : "That did not work." });
      load();
    } finally {
      setBusy(false);
      setConfirmOut(false);
    }
  }

  if (problem) return <><PageHead eyebrow="Time & attendance" title="Clock in and out" /><EmptyState icon="◷" title={problem} /></>;
  if (!status) return <SkeletonPage variant="dashboard" actions={0} />;

  const localTime = now.toLocaleTimeString([], { timeZone: status.timezone, hour: "2-digit", minute: "2-digit" });
  const localDate = now.toLocaleDateString([], { timeZone: status.timezone, weekday: "long", day: "numeric", month: "long" });

  return (
    <>
      <PageHead eyebrow="Time & attendance" title="Clock in and out" subtitle="Your working time is recorded in your location's time zone." />
      {confirmation && <Banner tone={confirmation.tone}>{confirmation.text}</Banner>}
      {status.restriction?.type !== "none" && status.restriction?.message && <div className="callout blue" style={{ marginBottom: 14 }}>{status.restriction.message}</div>}
      {!status.enabled ? (
        <Panel><EmptyState icon="◷" title="Your company does not record attendance in M.Y HRMS" /></Panel>
      ) : (
        <div className="grid two">
          <Panel title={localDate} subtitle={`${status.timezone} · ${status.shift ? shiftLabel(status.shift) : "No shift set for today"}`} right={status.clocked_in ? <Badge tone="green" label="Clocked in" /> : status.clocked_out_today ? <Badge tone="gray" label="Clocked out" /> : <Badge tone="gray" label="Not clocked in" />}>
            <div style={{ textAlign: "center", padding: "10px 0 18px" }}>
              <div style={{ fontSize: 46, fontWeight: 750, letterSpacing: -1 }}>{localTime}</div>
              {status.open_shift && <div className="tiny">Since {status.open_shift.clock_in_local.slice(11)} · {hours(status.open_shift.minutes)} so far</div>}
            </div>
            <div className="stack">
              {!status.clocked_out_today && <Field label="Note" optional><input className="input" value={note} onChange={(event) => setNote(event.target.value)} placeholder="e.g. Working from the client site" /></Field>}
              {status.clocked_in ? (
                <Button className="btn danger block" style={{ padding: 14 }} disabled={busy} onClick={async () => { setStatus(await api<Status>("/me/clock")); setConfirmOut(true); }}>Clock out</Button>
              ) : status.clocked_out_today ? (
                <div className="callout blue">You clocked out at {status.clocked_out_at_local?.slice(11)}. You can clock in again tomorrow. Clocked out by mistake? Ask for a correction from My attendance.</div>
              ) : (
                <Button className="btn primary block" style={{ padding: 14 }} disabled={busy} onClick={() => press("in")}>Clock in</Button>
              )}
            </div>
          </Panel>
          <Panel title="Today">
            <div className="statnum">{hours(status.minutes_today)}</div>
            <div className="tiny">Worked today, including the current shift{status.today.expected_minutes > 0 ? ` · committed ${hours(status.today.expected_minutes)}` : ""}.</div>
            <div style={{ marginTop: 12 }}><DayBadges day={status.today} /></div>
            {status.today_shifts.length > 0 && (
              <div className="tablewrap" style={{ marginTop: 14 }}><table>
                <thead><tr><th>In</th><th>Out</th><th style={{ textAlign: "right" }}>Time</th></tr></thead>
                <tbody>
                  {status.today_shifts.map((shift) => (
                    <tr key={shift.id}>
                      <td>{shift.clock_in_local.slice(11)}</td>
                      <td>{shift.clock_out_local ? shift.clock_out_local.slice(11) : <Badge tone="green" label="Now" />}</td>
                      <td style={{ textAlign: "right" }}>{hours(shift.minutes)}</td>
                    </tr>
                  ))}
                  <tr><td colSpan={2}><strong>{status.multiple_clock_ins_allowed ? "Total so far" : "Total"}</strong></td><td style={{ textAlign: "right" }}><strong>{hours(status.minutes_today)}</strong></td></tr>
                </tbody>
              </table></div>
            )}
            {status.multiple_clock_ins_allowed && <div className="tiny" style={{ marginTop: 8 }}>You can clock in and out more than once today. Your day&apos;s total is settled after the day ends.</div>}
          </Panel>
        </div>
      )}
      {confirmOut && status.open_shift && (
        <ClockOutConfirm
          workedMinutes={status.minutes_today}
          expectedMinutes={status.today.expected_minutes}
          shift={status.shift}
          timezone={status.timezone}
          multipleAllowed={status.multiple_clock_ins_allowed}
          onConfirm={() => press("out")}
          onCancel={() => setConfirmOut(false)}
        />
      )}
    </>
  );
}

export default function Page() {
  return (
    <Guard permissions={["self.attendance.clock"]}>
      <ClockPage />
    </Guard>
  );
}
