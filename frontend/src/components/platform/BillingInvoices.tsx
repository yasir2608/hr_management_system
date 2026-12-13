"use client";

import { useCallback, useEffect, useState } from "react";
import { Badge, Banner, EmptyState, Field, Modal, Panel, Table, formatDate, money, LoadingPanel, Button } from "@/components/ui";
import { api, ApiError } from "@/lib/api";
import { PRODUCT_LABELS } from "@/components/platform/Billing";

export type BillingInvoice = {
  id: string; company_id: string; company: string | null; company_subscription_id: string | null; reference: string; amount: string; currency: string;
  notes: string | null; status: "issued" | "paid" | "void"; void_reason: string | null; period_start: string | null; period_end: string | null;
  issued_on: string; due_on: string; display_status: "issued" | "overdue" | "paid" | "void"; created_by: string | null;
  paid_on: string | null; payment_method: string | null; payment_method_label: string | null; payment_reference: string | null;
  payment_note: string | null; payment_recorded_by: string | null; payment_recorded_at: string | null;
};
type Suggestion = {
  company_subscription_id: string; product: string; plan_name: string; reference: string; period_start: string; period_end: string;
  amount: string; currency: string; issued_on: string; due_on: string; basis: string;
};

const INVOICE_TONES: Record<string, string> = { issued: "blue", overdue: "red", paid: "green", void: "gray" };

/** The payment line under a paid invoice's status. */
export function PaymentLine({ invoice }: { invoice: BillingInvoice }) {
  if (!invoice.paid_on) return null;
  return <div className="tiny">Paid {formatDate(invoice.paid_on)}{invoice.payment_method_label && ` · ${invoice.payment_method_label}`}{invoice.payment_reference && ` · ${invoice.payment_reference}`}</div>;
}

export function InvoiceStatus({ status }: { status: string }) {
  return <Badge tone={INVOICE_TONES[status] ?? "gray"} label={status.charAt(0).toUpperCase() + status.slice(1)} />;
}

/** A company's invoices from Short Teams, with create, correct and void for operations staff. */
export function InvoicesPanel({ companyId }: { companyId: string }) {
  const [data, setData] = useState<{ data: BillingInvoice[]; suggestions: Suggestion[]; payment_methods: Record<string, string>; can_manage: boolean } | null>(null);
  const [editing, setEditing] = useState<BillingInvoice | "new" | null>(null);
  const [voiding, setVoiding] = useState<BillingInvoice | null>(null);
  const [paying, setPaying] = useState<BillingInvoice | null>(null);
  const [undoing, setUndoing] = useState<BillingInvoice | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  const load = useCallback(async () => {
    setData(await api(`/platform/companies/${companyId}/invoices`, { noCompany: true }));
  }, [companyId]);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- initial fetch
    void load();
  }, [load]);

  if (!data) return <LoadingPanel body="table" rows={5} cols={5} />;
  const done = (message: string) => { setEditing(null); setVoiding(null); setPaying(null); setUndoing(null); setNotice(message); void load(); };

  return (
    <Panel
      title="Invoices from Short Teams"
      subtitle="Subscription invoices raised to this customer. Not payroll, and not contractor invoices."
      right={data.can_manage && <button className="btn soft" onClick={() => setEditing("new")}>New invoice</button>}
      bodyless={data.data.length > 0}
    >
      {notice && <div style={{ padding: "10px 16px 0" }}><Banner tone="success">{notice}</Banner></div>}
      {data.data.length === 0 ? (
        <EmptyState icon="▤" title="No invoices yet">
          {data.suggestions.length > 0
            ? `Next suggested: ${data.suggestions.map((next) => `${PRODUCT_LABELS[next.product] ?? next.product} ${formatDate(next.period_start)} – ${formatDate(next.period_end)}, ${money(next.amount, next.currency)}`).join("; ")}.`
            : "Record an agreement first to get a suggested invoice."}
        </EmptyState>
      ) : (
        <Table headers={["Reference", "Period", "Amount", "Issued", "Due", "Status", ""]}>
          {data.data.map((invoice) => (
            <tr key={invoice.id}>
              <td><strong>{invoice.reference}</strong>{invoice.notes && <div className="tiny">{invoice.notes}</div>}</td>
              <td>{invoice.period_start ? `${formatDate(invoice.period_start)} – ${formatDate(invoice.period_end)}` : "—"}</td>
              <td>{money(invoice.amount, invoice.currency)}</td>
              <td>{formatDate(invoice.issued_on)}</td>
              <td>{formatDate(invoice.due_on)}</td>
              <td><InvoiceStatus status={invoice.display_status} />{invoice.void_reason && <div className="tiny">{invoice.void_reason}</div>}<PaymentLine invoice={invoice} /></td>
              <td style={{ textAlign: "right", whiteSpace: "nowrap" }}>
                {data.can_manage && invoice.status === "issued" && <><button className="btn soft" onClick={() => setPaying(invoice)}>Mark paid</button> <button className="btn" onClick={() => setEditing(invoice)}>Correct</button> <button className="btn" onClick={() => setVoiding(invoice)}>Void</button></>}
                {data.can_manage && invoice.status === "paid" && <button className="btn" onClick={() => setUndoing(invoice)}>Undo payment</button>}
              </td>
            </tr>
          ))}
        </Table>
      )}
      {editing && <InvoiceForm companyId={companyId} invoice={editing === "new" ? undefined : editing} suggestions={data.suggestions} onClose={() => setEditing(null)} onSaved={() => done(editing === "new" ? "Invoice recorded." : "Invoice corrected.")} />}
      {voiding && <VoidInvoice companyId={companyId} invoice={voiding} onClose={() => setVoiding(null)} onSaved={() => done("Invoice voided.")} />}
      {paying && <RecordPayment companyId={companyId} invoice={paying} methods={data.payment_methods} onClose={() => setPaying(null)} onSaved={() => done(`${paying.reference} marked paid.`)} />}
      {undoing && <UndoPayment companyId={companyId} invoice={undoing} onClose={() => setUndoing(null)} onSaved={() => done(`Payment on ${undoing.reference} undone. The invoice is open again.`)} />}
    </Panel>
  );
}

function InvoiceForm({ companyId, invoice, suggestions, onClose, onSaved }: { companyId: string; invoice?: BillingInvoice; suggestions: Suggestion[]; onClose: () => void; onSaved: () => void }) {
  const today = new Date().toISOString().slice(0, 10);
  const formFrom = (source: BillingInvoice | Suggestion | undefined) => ({
    reference: source?.reference ?? "", company_subscription_id: source?.company_subscription_id ?? "",
    period_start: source?.period_start ?? "", period_end: source?.period_end ?? "", amount: source?.amount ?? "", currency: source?.currency ?? "USD",
    issued_on: source?.issued_on ?? today, due_on: source?.due_on ?? today, notes: invoice?.notes ?? "",
  });
  const [suggestion, setSuggestion] = useState<Suggestion | undefined>(invoice ? undefined : suggestions[0]);
  const [form, setForm] = useState(formFrom(invoice ?? suggestion));
  const choose = (subscriptionId: string) => {
    const next = suggestions.find((option) => option.company_subscription_id === subscriptionId);
    setSuggestion(next);
    setForm(formFrom(next));
  };
  const [error, setError] = useState<ApiError | null>(null);
  const fieldError = (key: string) => error?.errors[key]?.[0];
  const set = (patch: Partial<typeof form>) => setForm({ ...form, ...patch });

  async function save() {
    setError(null);
    try {
      await api(invoice ? `/platform/companies/${companyId}/invoices/${invoice.id}` : `/platform/companies/${companyId}/invoices`, {
        method: invoice ? "PUT" : "POST", noCompany: true,
        body: { ...form, amount: Number(form.amount), company_subscription_id: form.company_subscription_id || null, period_start: form.period_start || null, period_end: form.period_end || null, notes: form.notes || null },
      });
      onSaved();
    } catch (caught) {
      setError(caught instanceof ApiError ? caught : new ApiError("Could not save.", 0));
    }
  }

  return (
    <Modal title={invoice ? `Correct ${invoice.reference}` : "New invoice"} onClose={onClose} footer={<><button className="btn" onClick={onClose}>Cancel</button><Button className="btn primary" onClick={() => save()}>Save invoice</Button></>}>
      {error && <Banner tone="error">{error.message}</Banner>}
      {!invoice && suggestion && <Banner tone="info">Suggested from {suggestion.plan_name}: {suggestion.basis}. Change anything that differs from what was agreed.</Banner>}
      <div className="formgrid">
        {!invoice && suggestions.length > 1 && (
          <Field label="Product" required full>
            <select value={suggestion?.company_subscription_id ?? ""} onChange={(event) => choose(event.target.value)}>
              {suggestions.map((option) => <option key={option.company_subscription_id} value={option.company_subscription_id}>{PRODUCT_LABELS[option.product] ?? option.product} · {option.plan_name}</option>)}
            </select>
          </Field>
        )}
        <Field label="Reference" required error={fieldError("reference")}><input className="input" value={form.reference} onChange={(event) => set({ reference: event.target.value })} /></Field>
        <Field label="Amount" required error={fieldError("amount")}><input className="input" type="number" min={0} step="0.01" value={form.amount} onChange={(event) => set({ amount: event.target.value })} /></Field>
        <Field label="Currency" required error={fieldError("currency")}><input className="input" maxLength={3} value={form.currency} onChange={(event) => set({ currency: event.target.value.toUpperCase() })} /></Field>
        <Field label="Period from" optional error={fieldError("period_start")}><input className="input" type="date" value={form.period_start} onChange={(event) => set({ period_start: event.target.value })} /></Field>
        <Field label="Period to" optional error={fieldError("period_end")}><input className="input" type="date" value={form.period_end} onChange={(event) => set({ period_end: event.target.value })} /></Field>
        <Field label="Invoice date" required error={fieldError("issued_on")}><input className="input" type="date" value={form.issued_on} onChange={(event) => set({ issued_on: event.target.value })} /></Field>
        <Field label="Due date" required error={fieldError("due_on")}><input className="input" type="date" value={form.due_on} onChange={(event) => set({ due_on: event.target.value })} /></Field>
        <Field label="Notes" optional full error={fieldError("notes")}><textarea className="input" rows={2} value={form.notes} onChange={(event) => set({ notes: event.target.value })} /></Field>
      </div>
    </Modal>
  );
}

function VoidInvoice({ companyId, invoice, onClose, onSaved }: { companyId: string; invoice: BillingInvoice; onClose: () => void; onSaved: () => void }) {
  const [reason, setReason] = useState("");
  const [error, setError] = useState<ApiError | null>(null);

  async function save() {
    setError(null);
    try {
      await api(`/platform/companies/${companyId}/invoices/${invoice.id}/void`, { method: "POST", noCompany: true, body: { reason } });
      onSaved();
    } catch (caught) {
      setError(caught instanceof ApiError ? caught : new ApiError("Could not void the invoice.", 0));
    }
  }

  return (
    <Modal title={`Void ${invoice.reference}`} onClose={onClose} footer={<><button className="btn" onClick={onClose}>Cancel</button><Button className="btn danger" onClick={() => save()}>Void invoice</Button></>}>
      {error && <Banner tone="error">{error.message}</Banner>}
      <p className="tiny" style={{ marginBottom: 10 }}>The invoice is kept for the record, marked void.</p>
      <Field label="Reason" required error={error?.errors.reason?.[0]}><textarea className="input" rows={2} value={reason} onChange={(event) => setReason(event.target.value)} /></Field>
    </Modal>
  );
}

function RecordPayment({ companyId, invoice, methods, onClose, onSaved }: { companyId: string; invoice: BillingInvoice; methods: Record<string, string>; onClose: () => void; onSaved: () => void }) {
  const today = new Date().toISOString().slice(0, 10);
  const [form, setForm] = useState({ paid_on: today, payment_method: "bank_transfer", payment_reference: "", payment_note: "" });
  const [error, setError] = useState<ApiError | null>(null);
  const fieldError = (key: string) => error?.errors[key]?.[0];

  async function save() {
    setError(null);
    try {
      await api(`/platform/companies/${companyId}/invoices/${invoice.id}/payment`, {
        method: "POST", noCompany: true, body: { ...form, payment_reference: form.payment_reference || null, payment_note: form.payment_note || null },
      });
      onSaved();
    } catch (caught) {
      setError(caught instanceof ApiError ? caught : new ApiError("Could not record the payment.", 0));
    }
  }

  return (
    <Modal title={`Mark ${invoice.reference} paid`} onClose={onClose} footer={<><button className="btn" onClick={onClose}>Cancel</button><Button className="btn primary" onClick={() => save()}>Mark paid</Button></>}>
      {error && <Banner tone="error">{error.message}</Banner>}
      <Banner tone="info">Only mark the invoice paid once {money(invoice.amount, invoice.currency)} is confirmed received. Short Teams does not collect payments itself.</Banner>
      <div className="formgrid">
        <Field label="Payment received on" required error={fieldError("paid_on")}><input className="input" type="date" max={today} value={form.paid_on} onChange={(event) => setForm({ ...form, paid_on: event.target.value })} /></Field>
        <Field label="Method" required error={fieldError("payment_method")}>
          <select className="input" value={form.payment_method} onChange={(event) => setForm({ ...form, payment_method: event.target.value })}>
            {Object.entries(methods).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
          </select>
        </Field>
        <Field label="Payment reference" optional error={fieldError("payment_reference")}><input className="input" value={form.payment_reference} onChange={(event) => setForm({ ...form, payment_reference: event.target.value })} /></Field>
        <Field label="Note" optional full error={fieldError("payment_note")}><textarea className="input" rows={2} value={form.payment_note} onChange={(event) => setForm({ ...form, payment_note: event.target.value })} /></Field>
      </div>
    </Modal>
  );
}

function UndoPayment({ companyId, invoice, onClose, onSaved }: { companyId: string; invoice: BillingInvoice; onClose: () => void; onSaved: () => void }) {
  const [reason, setReason] = useState("");
  const [error, setError] = useState<ApiError | null>(null);

  async function save() {
    setError(null);
    try {
      await api(`/platform/companies/${companyId}/invoices/${invoice.id}/payment`, { method: "DELETE", noCompany: true, body: { reason } });
      onSaved();
    } catch (caught) {
      setError(caught instanceof ApiError ? caught : new ApiError("Could not undo the payment.", 0));
    }
  }

  return (
    <Modal title={`Undo payment on ${invoice.reference}`} onClose={onClose} footer={<><button className="btn" onClick={onClose}>Cancel</button><Button className="btn danger" onClick={() => save()}>Undo payment</Button></>}>
      {error && <Banner tone="error">{error.message}</Banner>}
      <p className="tiny" style={{ marginBottom: 10 }}>The invoice goes back to issued. The removed payment and your reason stay in the activity history.</p>
      <Field label="Reason" required error={error?.errors.reason?.[0]}><textarea className="input" rows={2} value={reason} onChange={(event) => setReason(event.target.value)} /></Field>
    </Modal>
  );
}
