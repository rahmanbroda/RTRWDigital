import type { Metadata } from "next";
import Link from "next/link";
import { ArrowRight, Landmark, ShieldCheck, Users } from "lucide-react";
import { SystemStatusCard } from "@/components/system-status-card";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";

export const metadata: Metadata = {
  title: "Beranda",
};

const highlights = [
  {
    icon: Users,
    title: "Data warga terpusat",
    description:
      "RW, RT, rumah, KK, dan anggota keluarga tercatat rapi dengan registrasi akun KK yang terverifikasi.",
  },
  {
    icon: Landmark,
    title: "Kas RT dan kas RW terpisah",
    description:
      "Iuran, pembayaran, dan setoran antar-kas dicatat dengan transaksi tertaut agar mudah direkonsiliasi.",
  },
  {
    icon: ShieldCheck,
    title: "Layanan warga terpantau",
    description:
      "Surat pengantar, aduan, SOS, kegiatan, ronda, dan bansos memiliki status serta riwayat yang jelas.",
  },
];

export default function HomePage() {
  return (
    <main className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-10 px-4 py-10 sm:px-6">
      <header className="flex flex-col gap-4">
        <Badge variant="secondary" className="w-fit">
          Phase 1 — Autentikasi &amp; Peran
        </Badge>
        <h1 className="text-3xl font-semibold tracking-tight sm:text-4xl">
          RT/RW Digital
        </h1>
        <p className="max-w-2xl text-base text-muted-foreground">
          Sistem informasi manajemen dan pelayanan masyarakat tingkat RT/RW:
          data warga, iuran, kas RT dan kas RW, surat pengantar, artikel,
          kegiatan, ronda, aduan, dan informasi publik dalam satu aplikasi.
        </p>
        <div className="flex flex-wrap gap-3">
          <Button asChild>
            <Link href="/login">
              Masuk
              <ArrowRight aria-hidden="true" />
            </Link>
          </Button>
          <Button asChild variant="outline">
            <Link href="/portal">Portal Warga</Link>
          </Button>
          <Button asChild variant="outline">
            <Link href="/register">Daftar &amp; Klaim KK</Link>
          </Button>
        </div>
        <p className="text-sm text-muted-foreground">
          Halaman landing publik lengkap, artikel, agenda, dan rekap Kas RW
          akan dibangun pada tahap pengembangan berikutnya (lihat
          docs/IMPLEMENTATION_ROADMAP.md).
        </p>
      </header>

      <section className="grid gap-4 sm:grid-cols-3">
        {highlights.map((highlight) => (
          <Card key={highlight.title}>
            <CardHeader>
              <highlight.icon
                className="mb-2 size-6 text-primary"
                aria-hidden="true"
              />
              <CardTitle>{highlight.title}</CardTitle>
              <CardDescription>{highlight.description}</CardDescription>
            </CardHeader>
          </Card>
        ))}
      </section>

      <SystemStatusCard />
    </main>
  );
}