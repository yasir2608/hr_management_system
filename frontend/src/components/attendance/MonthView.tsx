"use client";

import { useEffect, useState } from "react";
import { Badge, EmptyState, formatDate, Panel, Stat, Table, SkeletonRows } from "@/components/ui";
import { api } from "@/lib/api";
import { DAY_STATUS, DAY_TAG, hours, shiftLabel, timeOf, type Day, type MonthSummary, type Shift } from "./attendance";

/** The day's status with its late / left-early tags and what it means in minutes. */
export function DayBadges({ day }: { day: Pick<Day, "status" | "tags" | "short_by_minutes" | "late_by_minutes" | "left_early_by_minutes" | "holiday" | "leave"> }) {
  const status = DAY_STATUS[day.status];
  const details = [
    day.status === "short" && day.short_by_minutes > 0 ? `${hours(day.short_by_minutes)} short` : null,
    day.late_by_minutes > 0 ? `${hours(day.late_by_minutes)} late` : null,
    day.left_early_by_minutes > 0 ? `left ${hours(day.left_early_by_minutes)} early` : null,
    day.holiday,
    day.leave ? `${day.leave.type ?? "Leave"}${day.leave.half_day ? " (half day)" : ""}` : null,
  ].filter(Boolean);

  return (
    <div className="daybadges">
      <span className="row" style={{ gap: 4, flexWrap: "wrap" }}>
        <Badge tone={status.tone} label={status.label} />
        {day.tags.map((tag) => <Badge key={tag} tone={DAY_TAG[tag].tone} label={DAY_TAG[tag].label} />)}
      </span>
      {details.length > 0 && <div className="tiny">{details.join(" · ")}</div>}
    </div>
  );
}

/** One person's attendance for a month, day by day: worked, short, absent, on leave, holidays. */
export function MonthView({ path, title, extraColumn }: { path: string; title: string; extraColumn?: (day: Day, shift: Shift | null) => React.ReactNode }) {
  const [month, setMonth] = useState(new Date().toISOString().slice(0, 7));
  const [summary, setSummary] = useState<MonthSummary | null>(null);

  useEffect(() => {
    api<MonthSummary>(path, { query: { month } }).then(setSummary).catch(() => setSummary(null));
  }, [path, month]);

  const cols = extraColumn ? 8 : 7;

  return (
    <div className="stack">
      <div className="grid stats">
        <Stat label="Days worked" value={summary?.days_worked ?? "—"} note={summary ? `${hours(summary.total_minutes)} in total` : undefined} />
        <Stat label="Short days" value={summary?.short_days ?? "—"} note={summary && (summary.late_days > 0 || summary.left_early_days > 0) ? `${summary.late_days} late · ${summary.left_early_days} left early` : "Under the daily hours"} />
        <Stat label="Absent" value={summary?.absent_days ?? "—"} note={summary ? `${summary.leave_days} on leave · ${summary.holidays} holiday${summary.holidays === 1 ? "" : "s"}` : undefined} />
        <div className="panel stat"><div className="statlabel">Month</div><input className="input" type="month" value={month} onChange={(event) => setMonth(event.target.value)} style={{ marginTop: 8 }} /></div>
      </div>
      <Panel title={title} bodyless>
        {summary && summary.days.length === 0 ? <EmptyState icon="◷" title="Nothing recorded this month" /> : (
          <Table headers={["Date", "Day", "Shift", "In", "Out", "Time", "Note", ...(extraColumn ? [""] : [])]}>
            {!summary && <SkeletonRows rows={6} cols={cols} person={false} />}
            {summary?.days.flatMap((day) => [...(day.shifts.length > 0 ? day.shifts : [null]).map((shift, index) => (
              <tr key={shift?.id ?? day.date}>
                <td>{index === 0 ? formatDate(day.date) : ""}</td>
                <td>{index === 0 && <DayBadges day={day} />}</td>
                <td className="tiny">{index === 0 && day.shift !== undefined ? shiftLabel(day.shift) : ""}</td>
                <td>{shift ? timeOf(shift.clock_in_local) : "—"}</td>
                <td>{!shift ? "—" : shift.clock_out_local ? timeOf(shift.clock_out_local) : <Badge tone="amber" label="Still clocked in" />}</td>
                <td>{shift ? <>{hours(shift.minutes)}{shift.source !== "web" && <span className="tiny"> · {shift.source}</span>}</> : "—"}</td>
                <td className="muted" style={{ whiteSpace: "normal" }}>{shift?.note ?? "—"}</td>
                {extraColumn && <td style={{ textAlign: "right" }}>{extraColumn(day, shift)}</td>}
              </tr>
            )),
            // Several clock-ins on one day: their total, settled once the day is over.
            ...(day.shifts.length > 1 ? [(
              <tr key={`${day.date}-total`} className="daytotal">
                <td />
                <td className="tiny">{day.status === "in_progress" ? "Total so far (settled after the day ends)" : "Day total"}</td>
                <td />
                <td colSpan={2} className="tiny">{day.shifts.length} clock-ins</td>
                <td><strong>{hours(day.minutes)}</strong>{day.expected_minutes > 0 && <span className="tiny"> / {hours(day.expected_minutes)}</span>}</td>
                <td />
                {extraColumn && <td />}
              </tr>
            )] : []),
            ])}
          </Table>
        )}
      </Panel>
    </div>
  );
}
