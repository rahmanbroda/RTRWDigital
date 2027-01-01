"use client";

import { useState } from "react";
import Link from "next/link";
import {
  Building2,
  Home,
  Import,
  Landmark,
  Users,
  UserRound,
} from "lucide-react";
import { EventsSection } from "@/components/data/events-section";
import { HousesSection } from "@/components/data/houses-section";
import { HouseholdsSection } from "@/components/data/households-section";
import { ImportsSection } from "@/components/data/imports-section";
import { RegionSection } from "@/components/data/region-section";
import { ResidentsSection } from "@/components/data/residents-section";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { useAuth } from "@/providers/auth-provider";

const TAB_ROLES = {
  region: ["ketua_rw", "sekretaris_rw", "bendahara_rw", "ketua_rt", "sekretaris_rt", "bendahara_rt", "warga"],
  houses: ["ketua_rw", "sekretaris_rw", "bendahara_rw", "ketua_rt", "sekretaris_rt", "bendahara_rt", "warga"],
  households: ["ketua_rw", "sekretaris_rw", "bendahara_rw", "ketua_rt", "sekretaris_rt", "bendahara_rt", "warga"],
  residents: ["ketua_rw", "sekretaris_rw", "bendahara_rw", "ketua_rt", "sekretaris_rt", "bendahara_rt", "warga"],
  events: ["ketua_rw", "sekretaris_rw", "bendahara_rw", "ketua_rt", "sekretaris_rt", "bendahara_rt"],
  imports: ["ketua_rw", "sekretaris_rw", "ketua_rt", "sekretaris_rt", "bendahara_rt"],
} as const;

type TabId = keyof typeof TAB_ROLES;

const TABS: Array<{ id: TabId; label: string; icon: typeof Home }> = [
  { id: "region", label: "Wilayah", icon: Landmark },
  { id: "houses", label: "Rumah", icon: Home },
  { id: "households", label: "KK", icon: Building2 },
  { id: "residents", label: "Warga", icon: Users },
  { id: "events", label: "Peristiwa", icon: UserRound },
  { id: "imports", label: "Impor", icon: Import },
];

export function DataManagementView() {
  const { status, user } = useAuth();
  const [activeTab, setActiveTab] = useState<TabId>("region");

  if (status === "unknown") {
    return (
      <Card aria-label="Memuat sesi">
        <CardHeader>
          <CardTitle>Memuat sesi...</CardTitle>
          <CardDescription>
            Memeriksa status autentikasi ke server.
          </CardDescription>
        </CardHeader>
        <CardContent className="flex flex-col gap-2">
          <Skeleton className="h-5 w-48" />
          <Skeleton className="h-24 w-full" />
        </CardContent>
      </Card>
    );
  }

  if (status === "guest" || !user) {
    return (
      <Card>
        <CardHeader>
          <CardTitle>Data Wilayah & Kependudukan</CardTitle>
          <CardDescription>
            Anda belum masuk. Silakan masuk untuk mengelola wilayah, rumah, KK,
            warga, peristiwa, dan impor data.
          </CardDescription>
        </CardHeader>
        <CardContent className="flex flex-col gap-4">
          <div className="flex flex-wrap gap-3">
            <Button asChild>
              <Link href="/login/">Masuk</Link>
            </Button>
            <Button asChild variant="outline">
              <Link href="/portal/">Portal Warga</Link>
            </Button>
          </div>
        </CardContent>
      </Card>
    );
  }

  const roleCodes = new Set(user.roles.map((role) => role.code));
  const visibleTabs = TABS.filter((tab) =>
    (TAB_ROLES[tab.id] as readonly string[]).some((code) => roleCodes.has(code)),
  );
  const currentTab = visibleTabs.some((tab) => tab.id === activeTab)
    ? activeTab
    : visibleTabs[0]?.id ?? "region";

  return (
    <div className="flex flex-col gap-6">
      <Card>
        <CardHeader>
          <CardTitle>Data Wilayah & Kependudukan</CardTitle>
          <CardDescription>
            Kelola RW, RT, rumah, KK, dan warga sesuai kewenangan. Otorisasi
            penuh ditegakkan backend; tampilan hanya menyesuaikan peran.
          </CardDescription>
        </CardHeader>
        <CardContent className="flex flex-col gap-4">
          <div className="flex flex-wrap gap-2" role="tablist" aria-label="Modul data">
            {visibleTabs.map((tab) => (
              <Button
                key={tab.id}
                type="button"
                variant={currentTab === tab.id ? "default" : "outline"}
                size="sm"
                role="tab"
                aria-selected={currentTab === tab.id}
                onClick={() => setActiveTab(tab.id)}
              >
                <tab.icon aria-hidden="true" />
                {tab.label}
              </Button>
            ))}
          </div>
          <p className="text-sm text-muted-foreground">
            Kembali ke{" "}
            <Link className="underline underline-offset-4" href="/portal/">
              portal warga
            </Link>
            .
          </p>
        </CardContent>
      </Card>

      {currentTab === "region" && <RegionSection user={user} />}
      {currentTab === "houses" && <HousesSection user={user} />}
      {currentTab === "households" && <HouseholdsSection user={user} />}
      {currentTab === "residents" && <ResidentsSection user={user} />}
      {currentTab === "events" && <EventsSection />}
      {currentTab === "imports" && <ImportsSection user={user} />}
    </div>
  );
}
