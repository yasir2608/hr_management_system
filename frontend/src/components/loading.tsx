import type { CSSProperties, ReactNode } from "react";

/*
 * Loading UI shared by the company HRMS and the staff console.
 * Skeletons stand in for content while a page or panel loads; the spinner marks an action in progress.
 * Colours come from theme tokens in globals.css (.skel, .spinner), so both portals and both themes work.
 */

/** Circular rotating spinner. With a label it announces itself (role="status"); without one it is decorative. */
export function Spinner({ size = 14, label, className = "" }: { size?: number; label?: string; className?: string }) {
  return (
    <span
      className={`spinner ${className}`}
      style={{ width: size, height: size }}
      role={label ? "status" : undefined}
      aria-label={label}
      aria-hidden={label ? undefined : true}
    />
  );
}

/** A centred spinner for full-screen waits before any layout is known (sign-in checks, portal detection). */
export function PageSpinner({ label = "Loading" }: { label?: string }) {
  return (
    <div className="loadingpage" aria-busy="true">
      <Spinner size={28} label={label} />
    </div>
  );
}

/** The inside of a button: a spinner and the busy text while busy, the normal label otherwise. */
export function BusyLabel({ busy, busyText, children }: { busy: boolean; busyText?: ReactNode; children: ReactNode }) {
  if (!busy) return <>{children}</>;
  return (
    <span className="btnbusy">
      <Spinner />
      {busyText ?? children}
    </span>
  );
}

/** One grey placeholder block. */
export function Skeleton({ width, height = 12, radius, className = "", style }: { width?: number | string; height?: number | string; radius?: number | string; className?: string; style?: CSSProperties }) {
  return <span className={`skel ${className}`} style={{ width, height, borderRadius: radius, ...style }} aria-hidden="true" />;
}

const LINE_WIDTHS = ["100%", "92%", "78%", "86%", "64%", "72%"];

/** A few lines of placeholder text. */
export function SkeletonText({ lines = 3, gap = 9 }: { lines?: number; gap?: number }) {
  return (
    <div className="skeltext" style={{ gap }} aria-hidden="true">
      {Array.from({ length: lines }, (_, index) => (
        <Skeleton key={index} width={index === lines - 1 && lines > 1 ? "55%" : LINE_WIDTHS[index % LINE_WIDTHS.length]} />
      ))}
    </div>
  );
}

/** Placeholder rows for an existing table body: the first column looks like a person (avatar and two lines). */
export function SkeletonRows({ rows = 6, cols = 5, person = true }: { rows?: number; cols?: number; person?: boolean }) {
  return (
    <>
      {Array.from({ length: rows }, (_, row) => (
        <tr key={row} className="skelrow">
          {Array.from({ length: cols }, (_, col) => (
            <td key={col}>
              {row === 0 && col === 0 && <span className="sr-only" role="status">Loading</span>}
              {col === 0 && person ? (
                <div className="skelperson">
                  <Skeleton width={30} height={30} radius="50%" />
                  <div className="skeltext" style={{ gap: 6, flex: 1 }}>
                    <Skeleton width={`${70 - (row % 3) * 10}%`} />
                    <Skeleton width="45%" height={9} />
                  </div>
                </div>
              ) : (
                <Skeleton width={`${80 - ((row + col) % 4) * 12}%`} />
              )}
            </td>
          ))}
        </tr>
      ))}
    </>
  );
}

/** A whole placeholder table with a header row. */
export function SkeletonTable({ rows = 6, cols = 5, person = true }: { rows?: number; cols?: number; person?: boolean }) {
  return (
    <div className="tablewrap" aria-hidden="true">
      <table>
        <thead>
          <tr>
            {Array.from({ length: cols }, (_, col) => (
              <th key={col}><Skeleton width={col === 0 ? 90 : 60} height={9} /></th>
            ))}
          </tr>
        </thead>
        <tbody>
          <SkeletonRows rows={rows} cols={cols} person={person} />
        </tbody>
      </table>
    </div>
  );
}

/** A row of metric cards, laid out like Stat cards. */
export function SkeletonStats({ count = 4 }: { count?: number }) {
  return (
    <div className="grid stats" aria-hidden="true">
      {Array.from({ length: count }, (_, index) => (
        <div key={index} className="panel stat">
          <div className="statlabel"><Skeleton width="55%" /><Skeleton width={36} height={36} radius={9} /></div>
          <Skeleton width="45%" height={26} style={{ marginTop: 11 }} />
          <Skeleton width="65%" height={10} style={{ marginTop: 9 }} />
        </div>
      ))}
    </div>
  );
}

/** Label-and-input pairs in the form grid. */
export function SkeletonForm({ fields = 6 }: { fields?: number }) {
  return (
    <div className="formgrid" aria-hidden="true">
      {Array.from({ length: fields }, (_, index) => (
        <div key={index} className="field">
          <Skeleton width={`${30 + (index % 3) * 10}%`} height={10} />
          <Skeleton height={38} radius={8} />
        </div>
      ))}
    </div>
  );
}

type PanelBody = "text" | "table" | "form";

/** A panel with a title and placeholder body. */
export function SkeletonPanel({ body = "text", lines = 4, rows = 5, cols = 4, fields = 6, title = true }: { body?: PanelBody; lines?: number; rows?: number; cols?: number; fields?: number; title?: boolean }) {
  return (
    <section className="panel" aria-hidden="true">
      {title && (
        <div className="panelhd">
          <div className="skeltext" style={{ gap: 7, flex: 1 }}>
            <Skeleton width={160} height={14} />
            <Skeleton width={240} height={10} />
          </div>
        </div>
      )}
      {body === "table" ? <SkeletonTable rows={rows} cols={cols} /> : <div className="panelbody" style={title ? undefined : { paddingTop: 17 }}>{body === "form" ? <SkeletonForm fields={fields} /> : <SkeletonText lines={lines} />}</div>}
    </section>
  );
}

/** Marks a region as loading for assistive tech: aria-busy plus a screen-reader-only label. */
export function Busy({ label = "Loading", children, className = "" }: { label?: string; children: ReactNode; className?: string }) {
  return (
    <div className={`skelwrap ${className}`} aria-busy="true">
      <span className="sr-only" role="status">{label}</span>
      {children}
    </div>
  );
}

/** Loading stand-in for a table inside a panel. */
export function LoadingTable(props: { rows?: number; cols?: number; person?: boolean; label?: string }) {
  return <Busy label={props.label}><SkeletonTable {...props} /></Busy>;
}

/** Loading stand-in for text or a small section inside a panel. */
export function LoadingText({ lines = 3, label, pad = false }: { lines?: number; label?: string; pad?: boolean }) {
  return <Busy label={label} className={pad ? "skelpad" : ""}><SkeletonText lines={lines} /></Busy>;
}

/** Loading stand-in for a form inside a panel. */
export function LoadingForm({ fields = 6, label, pad = false }: { fields?: number; label?: string; pad?: boolean }) {
  return <Busy label={label} className={pad ? "skelpad" : ""}><SkeletonForm fields={fields} /></Busy>;
}

/** Loading stand-in for a whole panel (a tab's panel, a side panel on a detail page). */
export function LoadingPanel({ label, ...panel }: { body?: PanelBody; lines?: number; rows?: number; cols?: number; fields?: number; title?: boolean; label?: string }) {
  return <Busy label={label}><SkeletonPanel {...panel} /></Busy>;
}

/** Placeholder page title row: title and subtitle, with action buttons on the right. */
export function SkeletonHead({ actions = 1 }: { actions?: number }) {
  return (
    <div className="pagehead" aria-hidden="true">
      <div className="skeltext" style={{ gap: 9, flex: 1 }}>
        <Skeleton width={220} height={24} radius={7} />
        <Skeleton width={320} height={11} style={{ maxWidth: "80%" }} />
      </div>
      {actions > 0 && (
        <div className="actions">
          {Array.from({ length: actions }, (_, index) => <Skeleton key={index} width={104} height={36} radius={8} />)}
        </div>
      )}
    </div>
  );
}

/**
 * A whole page placeholder, shaped like the page that is loading:
 * - list: title, optional stat cards, a table
 * - detail: title, a profile header, two side-by-side panels and a table
 * - form: title and a form panel
 * - dashboard: title, stat cards, a table panel beside a text panel
 * - settings: title and a few stacked form panels
 */
export function SkeletonPage({ variant = "list", stats = 0, rows = 8, cols = 5, fields = 8, actions = 1, head = true, label }: { variant?: "list" | "detail" | "form" | "dashboard" | "settings"; stats?: number; rows?: number; cols?: number; fields?: number; actions?: number; head?: boolean; label?: string }) {
  return (
    <Busy label={label} className="skelpage">
      {head && <SkeletonHead actions={actions} />}
      {stats > 0 && <SkeletonStats count={stats} />}
      {variant === "list" && <SkeletonPanel body="table" rows={rows} cols={cols} />}
      {variant === "form" && <SkeletonPanel body="form" fields={fields} />}
      {variant === "settings" && (
        <>
          <SkeletonPanel body="form" fields={fields} />
          <SkeletonPanel body="form" fields={4} />
        </>
      )}
      {variant === "dashboard" && (
        <div className="grid two">
          <SkeletonPanel body="table" rows={5} cols={3} />
          <SkeletonPanel body="text" lines={6} />
        </div>
      )}
      {variant === "detail" && (
        <>
          <section className="panel" aria-hidden="true">
            <div className="panelbody skelprofile">
              <Skeleton width={56} height={56} radius="50%" />
              <div className="skeltext" style={{ gap: 9, flex: 1 }}>
                <Skeleton width={200} height={16} />
                <Skeleton width={280} height={10} style={{ maxWidth: "90%" }} />
              </div>
              <Skeleton width={72} height={22} radius={20} />
            </div>
          </section>
          <div className="grid split">
            <SkeletonPanel body="text" lines={5} />
            <SkeletonPanel body="text" lines={5} />
          </div>
          <SkeletonPanel body="table" rows={Math.min(rows, 5)} cols={cols} />
        </>
      )}
    </Busy>
  );
}
