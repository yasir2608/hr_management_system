import { Suspense } from "react";
import { AppShell } from "@/components/AppShell";
import { PageSpinner } from "@/components/ui";

export default function AppLayout({ children }: { children: React.ReactNode }) {
  // The shell reads the URL (current page, record ids), which is only known per request.
  return (
    <Suspense fallback={<PageSpinner label="Loading your workspace" />}>
      <AppShell>{children}</AppShell>
    </Suspense>
  );
}
