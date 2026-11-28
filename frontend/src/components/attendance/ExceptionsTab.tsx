"use client";

import { useEffect, useMemo, useState } from "react";
import { Badge, EmptyState, formatDate, Panel, Person, Table, SkeletonRows } from "@/components/ui";
import { api } from "@/lib/api";
import { hours, timeOf, type Shift } from "./attendance";

type ExceptionRow = { type: string; message: string; date: string; record: Shift | null; employee: { id: string; full_name: string } };

const LABELS: Record<string, { tone: string; label: string }> = {
  absent: { tone: "red", label: "Absent" },
  missing_clock_out: { tone: "red", label: "Missing clock-out" },
  short_day: { tone: "amber", label: "Short day" },
  late: { tone: "amber", label: "Late" },
  left_early: { tone: "amber", label: "Left early" },
  long_shift: { tone: "amber", label: "Long shift" },
  short_shift: { tone: "amber", label: "Very short shift" },
  worked_on_leave: { tone: "blue", label: "Worked on leave" },
};

/** Days that need a look: absences, short days, late arrivals, early leavers, missing clock-outs. */
export function ExceptionsTab() {
  const [rows, setRows] = useState<ExceptionRow[] | null>(null);
  const [type, setType] = useState("all");

  useEffect(() => {
    api<{ data: ExceptionRow[] }>("/attendance/exceptions").then((result) => setRows(result.data));
  }, []);

  const counts = useMemo(() => (rows ?? []).reduce<Record<string, number>>((all, row) => ({ ...all, [row.type]: (all[row.type] ?? 0) + 1 }), {}), [rows]);
  const shown = (rows ?? []).filter((row) => type === "all" || row.type === type).slice().reverse();

  return (
    <Panel
      title="Exceptions"
      subtitle="The last 30 days, newest first. Employees can ask for a correction or report a missed punch; managers and HR review it."
      right={
        <select style={{ width: 210 }} value={type} onChange={(event) => setType(event.target.value)} aria-label="Exception type">
          <option value="all">All exceptions ({rows?.length ?? 0})</option>
          {Object.entries(LABELS).map(([key, value]) => counts[key] ? <option key={key} value={key}>{value.label} ({counts[key]})</option> : null)}
        </select>
      }
      bodyless
    >
      {rows && shown.length === 0 ? <EmptyState icon="✓" title="Nothing unusual" /> : (
        <Table headers={["Employee", "Date", "In", "Out", "Time", "Exception"]}>
          {!rows && <SkeletonRows rows={6} cols={6} />}
          {shown.map((row, index) => (
            <tr key={`${row.employee.id}-${row.date}-${row.type}-${index}`}>
              <td><Person name={row.employee.full_name} /></td>
              <td>{formatDate(row.date)}</td>
              <td>{timeOf(row.record?.clock_in_local ?? null)}</td>
              <td>{timeOf(row.record?.clock_out_local ?? null)}</td>
              <td>{row.record ? hours(row.record.minutes) : "—"}</td>
              <td><Badge tone={LABELS[row.type]?.tone ?? "gray"} label={LABELS[row.type]?.label ?? row.type} /><div className="tiny">{row.message}</div></td>
            </tr>
          ))}
        </Table>
      )}
    </Panel>
  );
}
