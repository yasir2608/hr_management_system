"use client";

import { useCallback, useEffect, useState } from "react";
import { Banner, Button, EmptyState, Field, Form, formatDate, LoadingPanel, Panel, SubmitButton, Table } from "@/components/ui";
import { api, ApiError } from "@/lib/api";

type Settings = { shift_start_time: string | null; shift_end_time: string | null; late_grace_minutes: number; allow_multiple_clock_ins: boolean; standard_hours_per_day: number };
type Holiday = { id: string; date: string; name: string; location: { id: string; name: string } | null };
type Location = { id: string; name: string; is_active?: boolean };

/** The company's work shift, the grace period for late clock-ins, and public holidays. */
export function ShiftSettingsTab() {
  const [settings, setSettings] = useState<Settings | null>(null);
  const [error, setError] = useState<ApiError | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  useEffect(() => {
    api<Settings>("/attendance/settings").then(setSettings).catch((caught) => setError(caught instanceof ApiError ? caught : new ApiError("Could not load.", 0)));
  }, []);

  async function save(event: React.FormEvent) {
    event.preventDefault();
    if (!settings) return;
    setError(null);
    setNotice(null);
    try {
      const result = await api<Settings & { message: string }>("/attendance/settings", {
        method: "PUT",
        body: { shift_start_time: settings.shift_start_time || null, shift_end_time: settings.shift_end_time || null, late_grace_minutes: Number(settings.late_grace_minutes) || 0, allow_multiple_clock_ins: settings.allow_multiple_clock_ins },
      });
      setSettings(result);
      setNotice(result.message);
    } catch (caught) {
      setError(caught instanceof ApiError ? caught : new ApiError("Could not save.", 0));
    }
  }

  return (
    <div className="stack">
      {!settings ? (error ? <Banner tone="error">{error.message}</Banner> : <LoadingPanel body="form" fields={3} />) : (
        <Form onSubmit={save}>
          {notice && <Banner tone="success">{notice}</Banner>}
          {error && <Banner tone="error">{error.message}</Banner>}
          <Panel
            title="Work shift and clock-in rules"
            subtitle="Clocking in after the start plus the grace period marks the day late; clocking out before the end marks it as leaving early. Leave both times empty if you do not use a fixed shift."
            right={<SubmitButton className="btn primary" busyText="Saving…">Save</SubmitButton>}
          >
            <div className="formgrid">
              <Field label="Shift starts" error={error?.errors.shift_start_time?.[0]}>
                <input className="input" type="time" value={settings.shift_start_time ?? ""} onChange={(event) => setSettings({ ...settings, shift_start_time: event.target.value })} />
              </Field>
              <Field label="Shift ends" hint="Earlier than the start means the shift runs past midnight." error={error?.errors.shift_end_time?.[0]}>
                <input className="input" type="time" value={settings.shift_end_time ?? ""} onChange={(event) => setSettings({ ...settings, shift_end_time: event.target.value })} />
              </Field>
              <Field label="Grace period for late clock-in (minutes)" hint="For example, with a 09:00 start and 15 minutes, a clock-in at 09:15 is on time and 09:16 is late." error={error?.errors.late_grace_minutes?.[0]}>
                <input className="input" type="number" min={0} max={240} value={settings.late_grace_minutes} onChange={(event) => setSettings({ ...settings, late_grace_minutes: Number(event.target.value) })} />
              </Field>
              <Field label="Daily working hours" hint="A day with fewer hours worked is marked short. Set per employee on their record (job details).">
                <input className="input" value={`${Number(settings.standard_hours_per_day)} hours (company default)`} disabled />
              </Field>
              <label className="checkrow field full">
                <input type="checkbox" checked={settings.allow_multiple_clock_ins} onChange={(event) => setSettings({ ...settings, allow_multiple_clock_ins: event.target.checked })} />
                <span><strong>Allow more than one clock-in per day</strong><span className="tiny" style={{ display: "block" }}>Off: once employees clock out, they cannot clock in again until the next day (a mistaken clock-out is fixed with a correction). On: they can clock in and out several times a day, for example around a long lunch.</span></span>
              </label>
            </div>
          </Panel>
        </Form>
      )}
      <HolidaysPanel />
    </div>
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
