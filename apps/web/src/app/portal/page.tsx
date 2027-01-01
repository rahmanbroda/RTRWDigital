import type { Metadata } from "next";
import { PortalView } from "@/components/portal/portal-view";

export const metadata: Metadata = {
  title: "Portal Warga",
};

export default function PortalPage() {
  return (
    <main className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-6 px-4 py-10">
      <PortalView />
    </main>
  );
}
