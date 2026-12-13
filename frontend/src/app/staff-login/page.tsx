import type { Metadata } from "next";

/**
 * The staff console's sign-in: the shared sign-in page (it adapts to the admin address) with the console's own
 * tab title and icon. Served at admin.../login by src/proxy.ts.
 */
export const metadata: Metadata = {
  title: "Staff sign-in · Short Teams",
  icons: { icon: "/icon-staff.svg?v=2" },
};

export { default } from "../login/page";
