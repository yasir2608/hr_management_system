import type { Metadata } from "next";
import { AuthProvider } from "@/lib/auth";
import { themeInitScript } from "@/lib/theme";
import "./globals.css";
// Staff console theme (navy design), scoped to .staff so it never touches the company HRMS.
import "./staff.css";

export const metadata: Metadata = {
  title: "Short HR",
  description: "HR, attendance, leave and payroll for growing companies.",
  // The staff console sets its own title and icon (app/platform/layout.tsx, app/staff-login/page.tsx).
  icons: { icon: "/icon-company.svg?v=2" },
};

export default function RootLayout({ children }: LayoutProps<"/">) {
  return (
    // data-theme is set by the inline script before React hydrates, so React must not flag the difference.
    <html lang="en" suppressHydrationWarning>
      <head>
        <script dangerouslySetInnerHTML={{ __html: themeInitScript }} />
      </head>
      <body>
        <AuthProvider>{children}</AuthProvider>
      </body>
    </html>
  );
}
