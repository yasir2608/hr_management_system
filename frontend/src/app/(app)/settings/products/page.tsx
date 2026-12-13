"use client";

import { useCallback, useEffect, useState } from "react";
import { Guard } from "@/components/Guard";
import { Badge, Banner, Button, EmptyState, Field, Modal, PageHead, Panel, SkeletonPage, Table, formatDate, formatDateTime, money } from "@/components/ui";
import { PERIOD_LABELS } from "@/components/platform/Billing";
import { api, ApiError } from "@/lib/api";
import { useAuth } from "@/lib/auth";

type Agreement = {
  plan_name: string; price_basis: string; price: string; net_price: string | null; discount_percent: string | null; currency: string;
  billing_period: string; employee_limit: number | null; state: string; starts_on: string; ends_on: string | null; next_period_starts: string | null;
};
type ProductRequest = { id: string; action: "add" | "drop"; note: string | null; status: string; requested_by: string | null; requested_at: string };
type Product = {
  product: string; name: string; in_use: boolean; state: "active" | "trial" | "unbilled" | "upcoming" | "not_subscribed";
  current: Agreement | null; upcoming: Agreement | null; per_person: boolean; people_with_access: number | null; open_request: ProductRequest | null;
};
type Products = { company: string; products: Product[]; can_manage_people: boolean };

const ABOUT: Record<string, string> = {
  hr: "People records, leave, attendance, payroll and reports. Everyone in your company uses it.",
  tickets: "Issue tracking and an internal help desk. You choose which people use it.",
};

const STATES: Record<Product["state"], { tone: string; label: string }> = {
  active: { tone: "green", label: "Active" },
  trial: { tone: "blue", label: "Trial" },
  unbilled: { tone: "green", label: "In use" },
  upcoming: { tone: "amber", label: "Starting soon" },
  not_subscribed: { tone: "gray", label: "Not subscribed" },
};

/** The agreed price after any discount. Per-person products are charged per person given access, not per employee. */
function priceText(agreement: Agreement, perPerson: boolean) {
  const period = { monthly: "month", quarterly: "quarter", annual: "year" }[agreement.billing_period] ?? agreement.billing_period;
  const unit = agreement.price_basis === "per_employee" ? (perPerson ? " per person with access" : " per employee") : "";
  const price = `${money(agreement.net_price ?? agreement.price, agreement.currency)}${unit} / ${period}`;
  return agreement.discount_percent && Number(agreement.discount_percent) > 0 ? `${price} (${Number(agreement.discount_percent)}% off ${money(agreement.price, agreement.currency)})` : price;
}

function AgreementLines({ product }: { product: Product }) {
  const { current, upcoming } = product;

  return (
    <>
      {current && (
        <p>
          <strong>{current.plan_name}</strong> · {priceText(current, product.per_person)}
          <span className="tiny"> · billed {(PERIOD_LABELS[current.billing_period] ?? current.billing_period).toLowerCase()} since {formatDate(current.starts_on)}{current.ends_on ? `, ends ${formatDate(current.ends_on)}` : ""}</span>
        </p>
      )}
      {upcoming && <p><strong>{upcoming.plan_name}</strong> · {priceText(upcoming, product.per_person)}<span className="tiny"> · starts {formatDate(upcoming.starts_on)}</span></p>}
      {!current && product.state === "unbilled" && <p className="tiny">Your plan has not been recorded yet. Short Teams will contact you about it; you can keep using {product.name} meanwhile.</p>}
      {!current && !upcoming && product.state === "not_subscribed" && <p className="tiny">Your company does not have {product.name}.</p>}
    </>
  );
}

function ProductsPage() {
  // Giving or removing your own access changes the product switcher in the header.
  const { reloadAccess } = useAuth();
  const [data, setData] = useState<Products | null>(null);
  const [asking, setAsking] = useState<Product | null>(null);
  const [managing, setManaging] = useState<Product | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    setData(await api<Products>("/company/products"));
  }, []);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- initial fetch
    void load();
  }, [load]);

  async function withdraw(request: ProductRequest) {
    setError(null);
    try {
      const result = await api<{ message: string }>(`/company/product-requests/${request.id}/withdraw`, { method: "POST" });
      setNotice(result.message);
      await load();
    } catch (caught) {
      setError(caught instanceof ApiError ? caught.message : "Could not withdraw the request.");
    }
  }

  if (!data) return <SkeletonPage variant="list" stats={0} cols={3} actions={0} />;

  return (
    <>
      <PageHead eyebrow="Administration" title="Products" subtitle={`The Short products ${data.company} uses. Each product has its own plan and can be added or dropped on its own.`} />
      {notice && <Banner tone="success">{notice}</Banner>}
      {error && <Banner tone="error">{error}</Banner>}
      {data.products.map((product) => {
        const state = STATES[product.state];
        const request = product.open_request;

        return (
          <Panel
            key={product.product}
            title={<>{product.name} <Badge tone={state.tone} label={state.label} /></>}
            subtitle={ABOUT[product.product]}
            right={!request && (product.in_use
              ? <button className="btn" onClick={() => setAsking(product)}>Ask to drop</button>
              : product.state !== "upcoming" && <button className="btn primary" onClick={() => setAsking(product)}>Ask to add</button>)}
          >
            <AgreementLines product={product} />
            {product.per_person && product.in_use && (
              <p style={{ display: "flex", alignItems: "center", gap: 10, flexWrap: "wrap" }}>
                <span>{product.people_with_access === 1 ? "1 person has access." : `${product.people_with_access ?? 0} people have access.`}</span>
                <button className="btn soft" onClick={() => setManaging(product)}>{data.can_manage_people ? "Choose who uses it" : "See who uses it"}</button>
              </p>
            )}
            {request && (
              <div className="banner info" role="status" style={{ display: "flex", alignItems: "center", gap: 10, flexWrap: "wrap" }}>
                <span style={{ flex: 1 }}>
                  You asked Short Teams to {request.action} {product.name}{request.requested_by ? ` (${request.requested_by}, ${formatDateTime(request.requested_at)})` : ""}. They will contact you.
                  {request.note && <span className="tiny" style={{ display: "block" }}>Your note: {request.note}</span>}
                </span>
                <Button className="btn" onClick={() => withdraw(request)}>Withdraw request</Button>
              </div>
            )}
          </Panel>
        );
      })}
      <p className="tiny">Invoices for every product are on the Billing page. Short Messaging is coming later.</p>
      {asking && <AskForm product={asking} onClose={() => setAsking(null)} onSent={(message) => { setAsking(null); setNotice(message); void load(); }} />}
      {managing && <PeopleWithAccess product={managing} canManage={data.can_manage_people} onClose={() => setManaging(null)} onChanged={() => { void load(); void reloadAccess(); }} />}
    </>
  );
}

function AskForm({ product, onClose, onSent }: { product: Product; onClose: () => void; onSent: (message: string) => void }) {
  const action = product.in_use ? "drop" : "add";
  const [note, setNote] = useState("");
  const [error, setError] = useState<ApiError | null>(null);

  async function send() {
    setError(null);
    try {
      const result = await api<{ message: string }>(`/company/products/${product.product}/requests`, { method: "POST", body: { action, note: note || null } });
      onSent(result.message);
    } catch (caught) {
      setError(caught instanceof ApiError ? caught : new ApiError("Could not send the request.", 0));
    }
  }

  return (
    <Modal
      title={action === "add" ? `Add ${product.name}` : `Drop ${product.name}`}
      onClose={onClose}
      footer={<><button className="btn" onClick={onClose}>Cancel</button><Button className={`btn ${action === "drop" ? "danger" : "primary"}`} onClick={() => send()}>Send request</Button></>}
    >
      {error && <Banner tone="error">{error.message}</Banner>}
      <p style={{ marginBottom: 10 }}>
        {action === "add"
          ? `Short Teams will contact you to agree a plan for ${product.name}. Nothing changes until the plan is recorded.`
          : `Short Teams will confirm the last day of ${product.name}. Your other products and their plans are not affected.`}
      </p>
      {action === "drop" && product.product === "hr" && <Banner tone="info">Without Short HR, people in your company can no longer open HR pages. Your HR records are kept.</Banner>}
      <Field label="Note for Short Teams" optional hint={action === "add" ? "For example, how many people will use it, or when you want to start." : "For example, when you want it to end."} error={error?.errors.note?.[0]}>
        <textarea className="input" rows={3} maxLength={1000} value={note} onChange={(event) => setNote(event.target.value)} />
      </Field>
    </Modal>
  );
}

type Person = { membership_id: string; name: string; email: string; membership_status: string; has_access: boolean; access_since: string | null };

/** Who in the company may use a per-person product such as Short Ticketing. */
function PeopleWithAccess({ product, canManage, onClose, onChanged }: { product: Product; canManage: boolean; onClose: () => void; onChanged: () => void }) {
  const [people, setPeople] = useState<Person[] | null>(null);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    const result = await api<{ people: Person[] }>(`/company/products/${product.product}/access`);
    setPeople(result.people);
  }, [product.product]);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- initial fetch
    void load();
  }, [load]);

  async function change(person: Person) {
    setError(null);
    try {
      await api(`/company/products/${product.product}/access`, { method: "POST", body: { membership_ids: [person.membership_id], access: !person.has_access } });
      await load();
      onChanged();
    } catch (caught) {
      setError(caught instanceof ApiError ? caught.message : "Could not change access.");
    }
  }

  return (
    <Modal title={`Who uses ${product.name}`} onClose={onClose} footer={<button className="btn" onClick={onClose}>Done</button>}>
      {error && <Banner tone="error">{error}</Banner>}
      <p className="tiny" style={{ marginBottom: 10 }}>{product.name} is charged per person with access. Changes are kept in the activity history.</p>
      {!people ? <p className="tiny">Loading…</p> : people.length === 0 ? <EmptyState title="No people yet" /> : (
        <Table headers={["Person", "Access", ""]}>
          {people.map((person) => (
            <tr key={person.membership_id}>
              <td><strong>{person.name}</strong><div className="tiny">{person.email}</div></td>
              <td>{person.has_access ? <><Badge tone="green" label="Has access" />{person.access_since && <div className="tiny">Since {formatDate(person.access_since)}</div>}</> : <Badge tone="gray" label="No access" />}</td>
              <td style={{ textAlign: "right" }}>
                {canManage && (person.has_access || person.membership_status === "active") && (
                  <Button className={`btn ${person.has_access ? "" : "soft"}`} onClick={() => change(person)}>{person.has_access ? "Remove" : "Give access"}</Button>
                )}
              </td>
            </tr>
          ))}
        </Table>
      )}
    </Modal>
  );
}

export default function Page() {
  return (
    <Guard permissions={["company.settings.manage"]}>
      <ProductsPage />
    </Guard>
  );
}
