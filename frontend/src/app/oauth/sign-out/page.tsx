"use client";

import Link from "next/link";
import { useEffect, useRef, useState } from "react";
import { Banner, Button } from "@/components/ui";
import { api, ApiError } from "@/lib/api";
import { useAuth } from "@/lib/auth";

type Stage = "checking" | "leaving" | "confirm" | "signed-out";

/**
 * Signing out of another Short app (Short Ticketing) ends the shared Short sign-in too: the app sends the person here,
 * Short HR signs this browser out, and the person goes back to the app. If the app or its return address is not
 * registered, the person is asked first, so another site cannot sign them out unnoticed or use this page to send them
 * elsewhere.
 */
export default function SignOutPage() {
  const { status, user, signOut } = useAuth();
  const [stage, setStage] = useState<Stage>("checking");
  const [app, setApp] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const started = useRef(false);

  useEffect(() => {
    if (status === "loading" || started.current) return;
    started.current = true;
    const signedIn = status === "authenticated";

    const params = new URLSearchParams(window.location.search);
    api<{ redirect_to: string; app: string }>("/oauth/sign-out-return", {
      noCompany: true,
      query: {
        client_id: params.get("client_id"),
        post_logout_redirect_uri: params.get("post_logout_redirect_uri"),
        state: params.get("state"),
      },
    })
      .then(async (result) => {
        setApp(result.app);
        setStage("leaving");
        if (signedIn) await signOut();
        window.location.replace(result.redirect_to);
      })
      .catch((caught) => {
        setNotice(caught instanceof ApiError && caught.status !== 0 ? caught.message : null);
        setStage(signedIn ? "confirm" : "signed-out");
      });
  }, [status, signOut]);

  async function confirm() {
    await signOut();
    setStage("signed-out");
  }

  const heading = {
    checking: "Signing you out…",
    leaving: `Signing you out of Short${app ? ` and back to ${app}` : ""}…`,
    confirm: "Sign out of Short?",
    "signed-out": "You are signed out of Short",
  }[stage];

  return (
    <div className="authwrap">
      <div className="panel authcard">
        <div className="authhead">
          <div className="logo" style={{ margin: "auto" }}>✦</div>
          <h2>{heading}</h2>
          {stage === "confirm" && user && <div className="tiny">Signed in as {user.email}</div>}
        </div>
        {stage === "confirm" && (
          <div className="stack">
            {notice && <Banner tone="info">{notice}</Banner>}
            <p className="tiny">You opened a sign-out link. Signing out ends your Short sign-in in this browser for every Short app.</p>
            <Button className="btn primary block" busyText="Signing out…" onClick={confirm}>
              Sign out
            </Button>
            <Link className="btn block" style={{ textAlign: "center" }} href="/dashboard">Stay signed in</Link>
          </div>
        )}
        {stage === "signed-out" && (
          <div className="stack">
            <Link className="btn primary block" style={{ textAlign: "center" }} href="/login">Sign in again</Link>
          </div>
        )}
      </div>
    </div>
  );
}
