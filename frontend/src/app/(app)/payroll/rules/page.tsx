"use client";

import { Fragment, useEffect, useState } from "react";
import { Guard } from "@/components/Guard";
import { Badge, Banner, EmptyState, formatDate, PageHead, Panel, SkeletonPage, Table } from "@/components/ui";
import { api } from "@/lib/api";

type Version = { country: string; version: string; from: string; to: string | null; status: "current" | "past" | "upcoming"; figures: { label: string; value: string }[] };
type Data = { countries: { code: string; name: string; versions: Version[]; covers_today: boolean; covered_until: string | null }[]; note: string };

const STATUS: Record<Version["status"], { label: string; tone: string }> = { current: { label: "In force", tone: "green" }, upcoming: { label: "Upcoming", tone: "blue" }, past: { label: "Past", tone: "gray" } };

function RulesPage() {
  const [data, setData] = useState<Data | null>(null);

  useEffect(() => {
    api<Data>("/payroll/rules").then(setData);
  }, []);

  if (!data) return <SkeletonPage variant="list" cols={4} actions={0} />;
  const today = new Date().toLocaleDateString("en-CA");

  return (
    <>
      <PageHead eyebrow="Payroll" title="Tax rules" subtitle="The country rule versions payroll uses, the dates each covers and their main figures." />
      <Banner tone="info">{data.note}</Banner>
      {data.countries.map((country) => (
        <Fragment key={country.code}>
          {!country.covers_today && country.covered_until && country.covered_until < today && (
            <Banner tone="error">
              No {country.name} rule version covers today. Runs for pay periods ending after {formatDate(country.covered_until)} are blocked until the next tax year’s figures are added.
            </Banner>
          )}
          <Panel title={country.name} bodyless={country.versions.length > 0}>
            {country.versions.length === 0 ? <EmptyState title={`No ${country.name} rules yet`}>Runs for {country.name} cannot work out taxes until a rule version covers their pay period.</EmptyState> : (
              <Table headers={["Version", "Covers pay periods ending", "Main figures", "Status"]}>
                {country.versions.map((version) => (
                  <tr key={version.version}>
                    <td><strong>{version.version}</strong></td>
                    <td>{formatDate(version.from)} – {version.to ? formatDate(version.to) : "until replaced"}</td>
                    <td>{version.figures.map((figure) => <div key={figure.label} className="tiny">{figure.label}: <strong>{figure.value}</strong></div>)}</td>
                    <td><Badge tone={STATUS[version.status].tone} label={STATUS[version.status].label} /></td>
                  </tr>
                ))}
              </Table>
            )}
          </Panel>
        </Fragment>
      ))}
    </>
  );
}

export default function Page() {
  return (
    <Guard permissions={["payroll.view", "payroll.settings.manage"]}>
      <RulesPage />
    </Guard>
  );
}
