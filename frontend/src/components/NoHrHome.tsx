"use client";

import Link from "next/link";
import { PageHead, Panel } from "@/components/ui";
import { useAuth } from "@/lib/auth";

const PRODUCT_NAMES: Record<string, string> = { hr: "Short HR", tickets: "Short Ticketing", messages: "Short Messaging" };

/**
 * Shown in place of any Short HR page when the company does not have Short HR, for example a company that only takes
 * Short Ticketing. Its people still sign in here and administrators manage the shared account (people, products,
 * billing), but no Short HR data is requested or shown.
 */
export function NoHrHome() {
  const { company, can, access } = useAuth();
  if (!company) return null;
  const apps = access?.id === company.id ? access.apps : [];

  const products = company.products.map((product) => PRODUCT_NAMES[product] ?? product);
  const links = [
    can("company.settings.manage") && { href: "/settings/products", label: "Products", text: products.length ? "See your plans, or ask Short Teams to add Short HR." : "Ask Short Teams to add a product." },
    can("users.view", "users.manage") && { href: "/settings/users", label: "Users", text: company.products.includes("tickets") ? "Invite people and choose who uses Short Ticketing." : "Invite people and manage their access." },
    can("company.settings.manage") && { href: "/settings/billing", label: "Billing", text: "Your agreements and invoices from Short Teams." },
  ].filter((link): link is { href: string; label: string; text: string } => Boolean(link));

  return (
    <>
      <PageHead
        eyebrow={company.name}
        title="Short HR is not part of your plan"
        subtitle={products.length ? `${company.name} uses ${products.join(" and ")}. You sign in to every Short product with this account.` : `${company.name} has no active Short product at the moment.`}
      />
      {apps.length > 0 && (
        <p>
          {apps.map((app) => (
            <a key={app.product} className="btn primary" style={{ display: "inline-block", textDecoration: "none" }} href={app.url}>Open {app.name}</a>
          ))}
        </p>
      )}
      {links.length > 0 ? (
        <Panel title="Your company account" subtitle="People, products and billing are shared by every Short product.">
          <div className="stack">
            {links.map((link) => (
              <p key={link.href}>
                <Link className="link" href={link.href}><strong>{link.label}</strong></Link>
                <span className="tiny"> · {link.text}</span>
              </p>
            ))}
          </div>
        </Panel>
      ) : (
        <Panel>
          <p>Short HR pages are not available for your company. If you need Short HR, ask your company administrator.</p>
        </Panel>
      )}
    </>
  );
}
