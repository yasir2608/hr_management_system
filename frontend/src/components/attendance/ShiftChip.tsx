import type { WorkShift } from "./attendance";
import { SOURCE_LABEL } from "./shifts";

/** A small coloured label for the shift of a day; grey for a day off, dashed for no shift. */
export function ShiftChip({ shift, compact = false }: { shift: WorkShift | undefined; compact?: boolean }) {
  if (!shift) {
    return <span className="shift-chip none" title="No shift">{compact ? "—" : "No shift"}</span>;
  }

  if (shift.off) {
    return <span className="shift-chip off" title={shift.rotation ? `Day off (${shift.rotation})` : "Day off"}>Off</span>;
  }

  const start = shift.local_start ?? shift.start;
  const end = shift.local_end ?? shift.end;
  const title = [shift.name, start && end ? `${start}–${end}` : null, shift.source ? SOURCE_LABEL[shift.source] : null, shift.rotation ? shift.rotation : null].filter(Boolean).join(" · ");

  return (
    <span className={`shift-chip${shift.source === "request" ? " changed" : ""}`} style={{ ["--chip" as string]: shift.color ?? "#748198" }} title={title}>
      <strong>{shift.name}</strong>
      {!compact && start && end && <span>{start}–{end}</span>}
    </span>
  );
}
