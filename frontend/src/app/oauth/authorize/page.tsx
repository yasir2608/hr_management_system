"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import { Banner, Button } from "@/components/ui";
import { api, ApiError } from "@/lib/api";
import { useAuth } from "@/lib/auth";

/**
 * "Sign in with Short": other Short apps (Short Ticketing) send people here. Short HR's own sign-in runs first if
 * needed (with two-step sign-in and single sign-on rules), then Short HR approves the sign-in and sends the person
 * back to the app with a one-time code. Short apps are trusted, so there is no consent screen. Errors are shown here
 * and the person is never sent to an address Short HR has not checked.
 */
export default function AuthorizePage() {
  const { status, user, signOut } = useAuth();
  const router = useRouter();
  const [error, setError] = useState<string | null>(null);
  const [app, setApp] = useState<string | null>(null);
  const started = useRef(false);

  useEffect(() => {
    if (status === "loading") return;
    if (status === "guest") {
      router.replace(`/login?next=${encodeURIComponent(window.location.pathname + window.location.search)}`);
      return;
    }
    if (started.current) return;
    started.current = true;

    const params = Object.fromEntries(new URLSearchParams(window.location.search));
    api<{ redirect_to: string; app: string | null }>("/oauth/authorize", { body: params, noCompany: true })
      .then((result) => {
        setApp(result.app);
        window.location.replace(result.redirect_to);
      })
      .catch((caught) => setError(caught instanceof ApiError ? caught.message : "We could not sign you in to this app."));
  }, [status, router]);

  return (
    <div className="authwrap">
      <div className="panel authcard">
        <div className="authhead">
          <div className="logo" style={{ margin: "auto" }}>✦</div>
          <h2>{error ? "Sign-in did not work" : `Signing you in to ${app ?? "your Short app"}`}</h2>
          {user && <div className="tiny">Signed in to Short as {user.email}</div>}
        </div>
        {error ? (
          <div className="stack">
            <Banner tone="error">{error}</Banner>
            <p className="tiny">Go back to the app and try again. If this keeps happening, contact Short Teams support.</p>
            <Link className="btn block" style={{ textAlign: "center" }} href="/dashboard">Open Short HR</Link>
          </div>
        ) : (
          <div className="stack">
            <p className="tiny" style={{ textAlign: "center" }}>One moment…</p>
            {user && <Button className="btn block" onClick={() => signOut()}>Not you? Sign out</Button>}
          </div>
        )}
      </div>
    </div>
  );
}
