"use client";

import Link from "next/link";
import { useEffect, useRef, useState } from "react";
import { useAuth } from "@/lib/auth";

/**
 * Switches between the Short products, listing only what the company has and this person may use. It appears only
 * when there is another app to go to, so people who use Short HR alone see no change.
 */
export function ProductSwitcher() {
  const { company, access } = useAuth();
  const [open, setOpen] = useState(false);
  const box = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!open) return;
    const outside = (event: MouseEvent) => {
      if (box.current && !box.current.contains(event.target as Node)) setOpen(false);
    };
    const escape = (event: KeyboardEvent) => {
      if (event.key === "Escape") setOpen(false);
    };
    document.addEventListener("mousedown", outside);
    document.addEventListener("keydown", escape);
    return () => {
      document.removeEventListener("mousedown", outside);
      document.removeEventListener("keydown", escape);
    };
  }, [open]);

  // The list belongs to the company it was loaded for; show nothing while another company is being opened.
  const apps = company && access?.id === company.id ? access.apps : [];
  if (!company || apps.length === 0) return null;

  return (
    <div ref={box} className="switcher">
      <button type="button" className="switchbtn" onClick={() => setOpen((value) => !value)} aria-haspopup="menu" aria-expanded={open} aria-label="Switch product">
        <span aria-hidden="true">⊞</span>
        <span className="switchname">{company.has_hr ? "Short HR" : "Short"}</span>
      </button>
      {open && (
        <div className="menu" role="menu" aria-label="Your Short products">
          <div className="tiny" style={{ padding: "8px 10px" }}>Your products at {company.name}</div>
          {company.has_hr && (
            <Link role="menuitem" href="/dashboard" aria-current="true" onClick={() => setOpen(false)}>
              <strong>Short HR</strong>
              <div className="tiny">You are here</div>
            </Link>
          )}
          {apps.map((app) => (
            <a key={app.product} role="menuitem" href={app.url}>
              <strong>{app.name}</strong>
              <div className="tiny">Open</div>
            </a>
          ))}
        </div>
      )}
    </div>
  );
}
