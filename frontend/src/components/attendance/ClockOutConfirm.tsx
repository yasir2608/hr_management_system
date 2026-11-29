"use client";

import { Button, Modal } from "@/components/ui";
import { hours, type WorkShift } from "./attendance";

/** Local "HH:MM" now, in the employee's time zone. */
function nowIn(timezone: string) {
  return new Date().toLocaleTimeString("en-GB", { timeZone: timezone, hour: "2-digit", minute: "2-digit", hour12: false });
}

/** Whether "now" is before the end of the shift (a shift ending before it starts runs past midnight). */
function beforeShiftEnd(shift: NonNullable<WorkShift>, timezone: string) {
  const start = shift.local_start ?? shift.start;
  const end = shift.local_end ?? shift.end;
  if (shift.off || !start || !end) return false;
  const now = nowIn(timezone);
  return end > start ? now < end : now < end || now >= start;
}

/**
 * The step before a clock-out goes through: what was worked against the committed hours,
 * whether the day will be short or count as leaving early, and that there is no second
 * clock-in today.
 */
export function ClockOutConfirm({ workedMinutes, expectedMinutes, shift, timezone, multipleAllowed = false, onConfirm, onCancel }: {
  workedMinutes: number;
  expectedMinutes: number;
  shift: WorkShift;
  timezone: string;
  /** The company lets people clock in again later the same day. */
  multipleAllowed?: boolean;
  onConfirm: () => Promise<void>;
  onCancel: () => void;
}) {
  const short = expectedMinutes > 0 && workedMinutes < expectedMinutes;
  const early = shift !== null && beforeShiftEnd(shift, timezone);

  return (
    <Modal
      title="Clock out now?"
      onClose={onCancel}
      footer={<><button className="btn" onClick={onCancel}>Keep working</button><Button className="btn danger" onClick={onConfirm}>Clock out</Button></>}
    >
      <div className="stack">
        <p style={{ margin: 0 }}>You have worked <strong>{hours(workedMinutes)}</strong>{expectedMinutes > 0 && <> of your <strong>{hours(expectedMinutes)}</strong> day</>}.</p>
        {(short || early) && (
          <div className="callout amber" role="alert">
            {short && <div>You are <strong>{hours(expectedMinutes - workedMinutes)}</strong> short, so today will be marked <strong>short</strong>{multipleAllowed ? " unless you clock in again and make up the time" : ""}.</div>}
            {early && shift && <div>Your shift ends at <strong>{shift.local_end ?? shift.end}</strong>, so you will be marked as <strong>leaving early</strong>.</div>}
          </div>
        )}
        <p className="muted" style={{ margin: 0 }}>{multipleAllowed ? "You can clock in again later today if you come back." : "Once you clock out you cannot clock in again today. If you clock out by mistake, ask for a correction from My attendance."}</p>
      </div>
    </Modal>
  );
}
