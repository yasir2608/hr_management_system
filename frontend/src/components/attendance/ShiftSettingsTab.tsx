"use client";

import { useCallback, useEffect, useState } from "react";
import { Banner, Button, EmptyState, Field, Form, formatDate, LoadingPanel, Panel, SubmitButton, Table } from "@/components/ui";
import { api, ApiError } from "@/lib/api";

type Options = { roles: { key: string; name: string }[]; people: { id: string; name: string }[] };
type Settings = {
  allow_multiple_clock_ins: boolean;
  standard_hours_per_day: number;
  shift_change_approval: string[];
  shift_change_approval_text: string;
  shift_change_approval_warnings: string[];
  working_hours_change_approval: string[];
  working_hours_change_approval_text: string;
  working_hours_change_approval_warnings: string[];
  approval_presets: Record<string, string[]>;
  approval_options: Options;
};
type Holiday = { id: string; date: string; name: string; location: { id: string; name: string } | null };
type Location = { id: string; name: string; is_active?: boolean };

const PRESET_LABELS: Record<string, string> = { none: "No approval", manager: "Manager", hr: "HR", manager_then_hr: "Manager, then HR" };
const MAX_STEPS = 5;

/** Clock-in rules, who approves shift and working-hours changes, and public holidays. */
export function ShiftSettingsTab() {
  const [settings, setSettings] = useState<Settings | null>(null);
  const [error, setError] = useState<ApiError | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  useEffect(() => {
    api<Settings>("/attendance/settings").then(setSettings).catch((caught) => setError(caught instanceof ApiError ? caught : new ApiError("Could not load.", 0)));
  }, []);

  async function save(body: Partial<Settings>) {
    setError(null);
    setNotice(null);
    try {
      const result = await api<Settings & { message: string }>("/attendance/settings", { method: "PUT", body });
      setSettings(result);
      setNotice(result.message);
    } catch (caught) {
      setError(caught instanceof ApiError ? caught : new ApiError("Could not save.", 0));
    }
  }

  return (
    <div className="stack">
      {notice && <Banner tone="success">{notice}</Banner>}
      {error && <Banner tone="error">{error.message}</Banner>}
      {!settings ? (!error && <LoadingPanel body="form" fields={3} />) : (
        <>
          <Panel title="Clock-in rules" subtitle="Shifts, grace periods and daylight saving are set on the Shifts & rotations tab.">
            <div className="formgrid">
              <label className="checkrow field full">
                <input type="checkbox" checked={settings.allow_multiple_clock_ins} onChange={(event) => void save({ allow_multiple_clock_ins: event.target.checked })} />
                <span><strong>Allow more than one clock-in per day</strong><span className="tiny" style={{ display: "block" }}>Off: once employees clock out, they cannot clock in again until the next day (a mistaken clock-out is fixed with a correction). On: they can clock in and out several times a day, for example around a long lunch.</span></span>
              </label>
              <Field label="Daily working hours" hint="A day with fewer hours worked is marked short. Set per employee on their record, or through a working hours request.">
                <input className="input" value={`${Number(settings.standard_hours_per_day)} hours (company default)`} disabled />
              </Field>
            </div>
          </Panel>
          <ChainEditor
            title="Who approves shift changes"
            field="shift_change_approval"
            steps={settings.shift_change_approval}
            text={settings.shift_change_approval_text}
            warnings={settings.shift_change_approval_warnings}
            presets={settings.approval_presets}
            options={settings.approval_options}
            error={error}
            onSave={(steps) => save({ shift_change_approval: steps })}
          />
          <ChainEditor
            title="Who approves working hours changes"
            field="working_hours_change_approval"
            steps={settings.working_hours_change_approval}
            text={settings.working_hours_change_approval_text}
            warnings={settings.working_hours_change_approval_warnings}
            presets={settings.approval_presets}
            options={settings.approval_options}
            error={error}
            onSave={(steps) => save({ working_hours_change_approval: steps })}
          />
        </>
      )}
      <HolidaysPanel />
    </div>
  );
}

function stepKind(step: string) {
  if (step.startsWith("role:")) return "role";
  if (step.startsWith("user:")) return "user";
  return step;
}

/** An approval chain: a preset, or up to five steps in order (manager, manager's manager, a role, a person). */
function ChainEditor({ title, field, steps, text, warnings, presets, options, error, onSave }: {
  title: string; field: string; steps: string[]; text: string; warnings: string[]; presets: Record<string, string[]>; options: Options; error: ApiError | null; onSave: (steps: string[]) => Promise<void>;
}) {
  const [draft, setDraft] = useState<string[]>(steps);
  const [dirty, setDirty] = useState(false);
  const preset = Object.entries(presets).find(([, value]) => JSON.stringify(value) === JSON.stringify(draft))?.[0];
  const fieldError = error?.errors[field]?.[0] ?? Object.entries(error?.errors ?? {}).find(([key]) => key.startsWith(`${field}.`))?.[1]?.[0];

  function change(next: string[]) {
    setDraft(next);
    setDirty(true);
  }

  function setKind(index: number, kind: string) {
    const value = kind === "role" ? `role:${options.roles[0]?.key ?? "hr_admin"}` : kind === "user" ? `user:${options.people[0]?.id ?? ""}` : kind;
    change(draft.map((step, i) => (i === index ? value : step)));
  }

  return (
    <Panel
      title={title}
      subtitle={`Now: ${text}. Requests already waiting keep the approvers they started with; changes apply to new requests.`}
      right={dirty ? <div style={{ display: "flex", gap: 6 }}><button className="btn" onClick={() => { setDraft(steps); setDirty(false); }}>Undo</button><Button className="btn primary" onClick={async () => { await onSave(draft); setDirty(false); }}>Save</Button></div> : undefined}
    >
      <div className="preset-row" style={{ marginBottom: 12 }}>
        {Object.keys(presets).map((key) => <button key={key} type="button" className={`btn${preset === key ? " on" : ""}`} onClick={() => change(presets[key])}>{PRESET_LABELS[key] ?? key}</button>)}
        <button type="button" className={`btn${!preset ? " on" : ""}`} onClick={() => change(draft.length > 0 ? draft : ["manager"])}>Custom</button>
      </div>
      {draft.length === 0 ? <p className="tiny">No approval: changes apply as soon as they are asked for (still recorded in the activity history).</p> : (
        <div className="chain-steps">
          {draft.map((step, index) => (
            <div className="chain-step" key={index}>
              <span className="num">{index + 1}</span>
              <select aria-label={`Step ${index + 1} approver`} value={stepKind(step)} onChange={(event) => setKind(index, event.target.value)} style={{ maxWidth: 220 }}>
                <option value="manager">The employee&apos;s manager</option>
                <option value="second_manager">The manager&apos;s manager</option>
                <option value="role">Anyone with a role</option>
                <option value="user">A named person</option>
              </select>
              {stepKind(step) === "role" && (
                <select aria-label={`Step ${index + 1} role`} value={step.slice(5)} onChange={(event) => change(draft.map((item, i) => (i === index ? `role:${event.target.value}` : item)))} style={{ maxWidth: 240 }}>
                  {options.roles.map((role) => <option key={role.key} value={role.key}>{role.name}</option>)}
                </select>
              )}
              {stepKind(step) === "user" && (
                <select aria-label={`Step ${index + 1} person`} value={step.slice(5)} onChange={(event) => change(draft.map((item, i) => (i === index ? `user:${event.target.value}` : item)))} style={{ maxWidth: 240 }}>
                  {options.people.map((person) => <option key={person.id} value={person.id}>{person.name}</option>)}
                </select>
              )}
              <button className="btn" type="button" aria-label={`Move step ${index + 1} up`} disabled={index === 0} onClick={() => change(draft.map((item, i) => (i === index - 1 ? draft[index] : i === index ? draft[index - 1] : item)))}>↑</button>
              <button className="btn" type="button" aria-label={`Remove step ${index + 1}`} onClick={() => change(draft.filter((_, i) => i !== index))}>Remove</button>
            </div>
          ))}
        </div>
      )}
      {draft.length > 0 && draft.length < MAX_STEPS && <button className="btn" type="button" style={{ marginTop: 10 }} onClick={() => change([...draft, `role:${options.roles.find((role) => role.key === "hr_admin")?.key ?? options.roles[0]?.key}`])}>Add step</button>}
      {fieldError && <div style={{ marginTop: 10 }}><Banner tone="error">{fieldError}</Banner></div>}
      {!dirty && warnings.length > 0 && <div style={{ marginTop: 10 }}><Banner tone="info">{warnings.join(" ")}</Banner></div>}
      <p className="tiny" style={{ marginTop: 10 }}>Steps with nobody to ask (no manager) are skipped, nobody approves their own request, and the same approver twice in a row decides once. If no step is left, HR administrators decide.</p>
    </Panel>
  );
}

function HolidaysPanel() {
  const [year, setYear] = useState(new Date().getFullYear());
  const [holidays, setHolidays] = useState<Holiday[] | null>(null);
  const [locations, setLocations] = useState<Location[]>([]);
  const [form, setForm] = useState({ date: "", name: "", location_id: "" });
  const [error, setError] = useState<ApiError | null>(null);

  const load = useCallback(async () => {
    setHolidays((await api<{ data: Holiday[] }>("/company/holidays", { query: { year: String(year) } })).data);
  }, [year]);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- fetch when the year changes
    void load();
  }, [load]);

  useEffect(() => {
    api<{ data: Location[] }>("/locations").then((result) => setLocations(result.data.filter((item) => item.is_active !== false))).catch(() => setLocations([]));
  }, []);

  async function add(event: React.FormEvent) {
    event.preventDefault();
    setError(null);
    try {
      await api("/company/holidays", { body: { ...form, location_id: form.location_id || null } });
      setForm({ date: "", name: "", location_id: form.location_id });
      await load();
    } catch (caught) {
      setError(caught instanceof ApiError ? caught : new ApiError("Could not add the holiday.", 0));
    }
  }

  async function remove(id: string) {
    await api(`/company/holidays/${id}`, { method: "DELETE" });
    await load();
  }

  return (
    <Panel
      title="Holidays"
      subtitle="Public holidays and company days off. Nobody is marked absent on a holiday, and holidays do not count towards leave."
      right={<select style={{ width: 110 }} value={year} onChange={(event) => setYear(Number(event.target.value))} aria-label="Year">{[year - 1, year, year + 1].map((item) => <option key={item} value={item}>{item}</option>)}</select>}
      bodyless
    >
      <Form onSubmit={add}>
        <div className="formgrid" style={{ padding: 16 }}>
          {error && <div className="full"><Banner tone="error">{error.message}</Banner></div>}
          <Field label="Date" required error={error?.errors.date?.[0]}><input className="input" type="date" value={form.date} onChange={(event) => setForm({ ...form, date: event.target.value })} /></Field>
          <Field label="Name" required error={error?.errors.name?.[0]}><input className="input" value={form.name} onChange={(event) => setForm({ ...form, name: event.target.value })} placeholder="e.g. New Year's Day" /></Field>
          <Field label="Applies to" error={error?.errors.location_id?.[0]}>
            <select value={form.location_id} onChange={(event) => setForm({ ...form, location_id: event.target.value })}>
              <option value="">Every location</option>
              {locations.map((location) => <option key={location.id} value={location.id}>{location.name}</option>)}
            </select>
          </Field>
          <div style={{ alignSelf: "end" }}><SubmitButton className="btn primary" busyText="Adding…">Add holiday</SubmitButton></div>
        </div>
      </Form>
      {holidays && holidays.length === 0 ? <EmptyState icon="☀" title={`No holidays in ${year} yet`} /> : (
        <Table headers={["Date", "Holiday", "Applies to", ""]}>
          {holidays?.map((holiday) => (
            <tr key={holiday.id}>
              <td>{formatDate(holiday.date)}</td>
              <td><strong>{holiday.name}</strong></td>
              <td>{holiday.location?.name ?? "Every location"}</td>
              <td style={{ textAlign: "right" }}><Button className="btn" onClick={() => remove(holiday.id)}>Remove</Button></td>
            </tr>
          ))}
        </Table>
      )}
    </Panel>
  );
}
