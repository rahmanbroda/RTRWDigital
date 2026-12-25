"use client";

import { useCallback, useEffect, useState } from "react";
import { RefreshCw, ServerCrash } from "lucide-react";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { getHealth, type HealthData } from "@/services/health.service";

type LoadState =
  | { kind: "loading" }
  | { kind: "error"; message: string }
  | { kind: "ready"; health: HealthData };

/**
 * Contoh nyata pemakaian API client + layer service:
 * memanggil GET /api/health pada backend Laravel dan menampilkan hasilnya.
 */
export function SystemStatusCard() {
  const [state, setState] = useState<LoadState>({ kind: "loading" });
  const [reloadKey, setReloadKey] = useState(0);

  useEffect(() => {
    let active = true;

    getHealth()
      .then((response) => {
        if (active) {
          setState({ kind: "ready", health: response.data });
        }
      })
      .catch((error: unknown) => {
        if (active) {
          setState({
            kind: "error",
            message:
              error instanceof Error
                ? error.message
                : "Gagal memuat status sistem.",
          });
        }
      });

    return () => {
      active = false;
    };
  }, [reloadKey]);

  const handleRetry = useCallback(() => {
    setState({ kind: "loading" });
    setReloadKey((key) => key + 1);
  }, []);

  return (
    <Card>
      <CardHeader>
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div>
            <CardTitle>Status Sistem</CardTitle>
            <CardDescription>
              Hasil pemanggilan{" "}
              <code className="font-mono text-xs">GET /api/health</code> pada
              backend Laravel.
            </CardDescription>
          </div>
          <Button
            variant="outline"
            size="sm"
            onClick={handleRetry}
            disabled={state.kind === "loading"}
          >
            <RefreshCw aria-hidden="true" />
            Muat ulang
          </Button>
        </div>
      </CardHeader>
      <CardContent className="flex flex-col gap-3">
        {state.kind === "loading" && (
          <div className="flex flex-col gap-2" aria-label="Memuat status sistem">
            <Skeleton className="h-5 w-40" />
            <Skeleton className="h-5 w-64" />
            <Skeleton className="h-5 w-52" />
          </div>
        )}

        {state.kind === "error" && (
          <Alert variant="destructive">
            <ServerCrash aria-hidden="true" />
            <AlertTitle>Backend tidak dapat dihubungi</AlertTitle>
            <AlertDescription>{state.message}</AlertDescription>
          </Alert>
        )}

        {state.kind === "ready" && (
          <>
            <div className="flex flex-wrap items-center gap-2">
              <Badge
                variant={
                  state.health.status === "ok" ? "default" : "destructive"
                }
              >
                {state.health.status === "ok" ? "Sehat" : "Bermasalah"}
              </Badge>
              <span className="text-muted-foreground">
                {state.health.application} · Laravel {state.health.laravel} ·
                PHP {state.health.php}
              </span>
            </div>
            <dl className="grid gap-1 text-sm sm:grid-cols-2">
              <div className="flex items-center gap-2">
                <dt className="text-muted-foreground">Database</dt>
                <dd className="flex items-center gap-2">
                  <Badge
                    variant={
                      state.health.components.database.status === "ok"
                        ? "secondary"
                        : "destructive"
                    }
                  >
                    {state.health.components.database.status}
                  </Badge>
                  <span className="text-muted-foreground">
                    {state.health.components.database.driver}
                  </span>
                </dd>
              </div>
              <div className="flex items-center gap-2">
                <dt className="text-muted-foreground">Penyimpanan</dt>
                <dd>
                  <Badge
                    variant={
                      state.health.components.storage.status === "ok"
                        ? "secondary"
                        : "destructive"
                    }
                  >
                    {state.health.components.storage.status}
                  </Badge>
                </dd>
              </div>
            </dl>
            <p className="text-xs text-muted-foreground">
              Waktu server: {state.health.server_time} (zona waktu{" "}
              {state.health.timezone})
            </p>
          </>
        )}
      </CardContent>
    </Card>
  );
}
