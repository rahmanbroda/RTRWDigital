import type { Metadata } from "next";
import Link from "next/link";
import { Info } from "lucide-react";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";

export const metadata: Metadata = {
  title: "Portal Warga",
};

const plannedSections = [
  "Beranda & pengumuman",
  "Tagihan dan riwayat pembayaran iuran",
  "Pengajuan surat pengantar",
  "Agenda & jadwal ronda",
  "Aduan, SOS, dan status bansos KK",
];

/**
 * Placeholder portal warga (Phase 1+).
 * Navigasi utama warga mengikuti PRD 9.3: Beranda, Layanan, Notifikasi, Profil.
 */
export default function PortalPage() {
  return (
    <main className="mx-auto flex w-full max-w-2xl flex-1 flex-col gap-6 px-4 py-10">
      <Card>
        <CardHeader>
          <Badge variant="secondary" className="w-fit">
            Dalam pengembangan
          </Badge>
          <CardTitle>Portal Warga</CardTitle>
          <CardDescription>
            Portal akan tersedia setelah modul autentikasi dan kependudukan
            dibangun pada tahap berikutnya.
          </CardDescription>
        </CardHeader>
        <CardContent className="flex flex-col gap-4">
          <Alert>
            <Info aria-hidden="true" />
            <AlertTitle>Rencana isi portal</AlertTitle>
            <AlertDescription>
              <ul className="mt-1 list-disc pl-5">
                {plannedSections.map((section) => (
                  <li key={section}>{section}</li>
                ))}
              </ul>
            </AlertDescription>
          </Alert>
          <p className="text-sm text-muted-foreground">
            Kembali ke{" "}
            <Link className="underline underline-offset-4" href="/">
              beranda
            </Link>
            .
          </p>
        </CardContent>
      </Card>
    </main>
  );
}
