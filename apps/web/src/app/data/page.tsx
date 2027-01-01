import type { Metadata } from "next";
import { DataManagementView } from "@/components/data/data-management-view";

export const metadata: Metadata = {
  title: "Data Wilayah & Kependudukan",
};

export default function DataPage() {
  return (
    <main className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-6 px-4 py-10">
      <DataManagementView />
    </main>
  );
}
