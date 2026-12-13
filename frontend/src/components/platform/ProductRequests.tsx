"use client";

import Link from "next/link";
import { useCallback, useEffect, useState } from "react";
import { Badge, Banner, Button, EmptyState, Field, LoadingPanel, Modal, Panel, Table, formatDateTime } from "@/components/ui";
import { PRODUCT_LABELS } from "@/components/platform/Billing";
import { api, ApiError } from "@/lib/api";

type ProductRequest = {
  id: string; company_id: string; company: string; product: string; action: "add" | "drop"; note: string | null; status: string;
  requested_by: string | null; requested_at: string; handled_by: string | null; handled_at: string | null; handled_note: string | null;
};
type Response = { data: ProductRequest[]; open_count: number; can_manage: boolean };

/**
 * Customers' requests to add or drop a Short product. Operations record or end the agreement on the company's page,
 * then mark the request handled here; the company sees that it was dealt with.
 */
export function ProductRequestsPanel() {
  const [status, setStatus] = useState<"open" | "all">("open");
  const [data, setData] = useState<Response | null>(null);
  const [handling, setHandling] = useState<ProductRequest | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  const load = useCallback(async () => {
    setData(await api<Response>(`/platform/product-requests?status=${status}`, { noCompany: true }));
  }, [status]);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- fetch when the filter changes
    void load();
  }, [load]);

  if (!data) return <LoadingPanel body="table" rows={2} cols={5} />;

  return (
    <Panel
      title={data.open_count > 0 ? `Product requests (${data.open_count} open)` : "Product requests"}
      subtitle="Customers asking to add or drop a Short product. Record or end the agreement on the company's page, then mark the request handled."
      right={<select style={{ width: 110 }} value={status} onChange={(event) => setStatus(event.target.value as "open" | "all")} aria-label="Show requests"><option value="open">Open</option><option value="all">All</option></select>}
      bodyless={data.data.length > 0}
    >
      {notice && <div style={{ padding: "10px 16px 0" }}><Banner tone="success">{notice}</Banner></div>}
      {data.data.length === 0 ? <EmptyState icon="✓" title={status === "open" ? "No open requests" : "No requests yet"} /> : (
        <Table headers={["Company", "Request", "Note", "Asked", "Status", ""]}>
          {data.data.map((request) => (
            <tr key={request.id}>
              <td><Link href={`/companies/${request.company_id}`}><strong>{request.company}</strong></Link></td>
              <td>{request.action === "add" ? "Add" : "Drop"} {PRODUCT_LABELS[request.product] ?? request.product}</td>
              <td style={{ maxWidth: 280, whiteSpace: "pre-wrap" }}>{request.note ?? "—"}</td>
              <td>{formatDateTime(request.requested_at)}{request.requested_by && <div className="tiny">{request.requested_by}</div>}</td>
              <td>
                <RequestStatus status={request.status} />
                {request.handled_at && <div className="tiny">{request.handled_by} · {formatDateTime(request.handled_at)}</div>}
                {request.handled_note && <div className="tiny">{request.handled_note}</div>}
              </td>
              <td style={{ textAlign: "right" }}>{data.can_manage && request.status === "open" && <button className="btn soft" onClick={() => setHandling(request)}>Mark handled</button>}</td>
            </tr>
          ))}
        </Table>
      )}
      {handling && (
        <HandleRequest
          request={handling}
          onClose={() => setHandling(null)}
          onSaved={(message) => { setHandling(null); setNotice(message); void load(); }}
        />
      )}
    </Panel>
  );
}

export function RequestStatus({ status }: { status: string }) {
  if (status === "open") return <Badge tone="amber" label="Open" />;
  if (status === "handled") return <Badge tone="green" label="Handled" />;
  return <Badge tone="gray" label="Withdrawn" />;
}

function HandleRequest({ request, onClose, onSaved }: { request: ProductRequest; onClose: () => void; onSaved: (message: string) => void }) {
  const [note, setNote] = useState("");
  const [error, setError] = useState<ApiError | null>(null);
  const product = PRODUCT_LABELS[request.product] ?? request.product;

  async function save() {
    setError(null);
    try {
      const result = await api<{ message: string }>(`/platform/product-requests/${request.id}/handle`, { method: "POST", noCompany: true, body: { note: note || null } });
      onSaved(result.message);
    } catch (caught) {
      setError(caught instanceof ApiError ? caught : new ApiError("Could not update the request.", 0));
    }
  }

  return (
    <Modal
      title={`${request.company}: ${request.action} ${product}`}
      onClose={onClose}
      footer={<><button className="btn" onClick={onClose}>Cancel</button><Button className="btn primary" onClick={() => save()}>Mark handled</Button></>}
    >
      {error && <Banner tone="error">{error.message}</Banner>}
      <p className="tiny" style={{ marginBottom: 10 }}>
        {request.action === "add"
          ? `Record the ${product} agreement on the company's page first. Marking the request handled does not change billing or access.`
          : `End the ${product} agreement on the company's page first. Marking the request handled does not change billing or access.`}
      </p>
      <Field label="What was done" optional hint="Kept in the platform activity." error={error?.errors.note?.[0]}>
        <textarea className="input" rows={2} value={note} onChange={(event) => setNote(event.target.value)} />
      </Field>
    </Modal>
  );
}
