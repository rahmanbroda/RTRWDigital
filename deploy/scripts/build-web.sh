#!/usr/bin/env bash
# ============================================================================
# RT/RW Digital — Build frontend static export (jalankan di mesin dev / CI)
# Hasil: apps/web/out/ (siap diunggah ke web root server LAMP/LEMP)
# ============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/../.." && pwd)"

cd "${REPO_ROOT}/apps/web"

# Produksi: API same-origin → NEXT_PUBLIC_API_BASE_URL kosong.
export NEXT_PUBLIC_API_BASE_URL="${NEXT_PUBLIC_API_BASE_URL:-}"
export NEXT_PUBLIC_APP_NAME="${NEXT_PUBLIC_APP_NAME:-RT/RW Digital}"

npm ci
npm run lint
npm run typecheck
npm run build

echo "OK: static export tersedia di ${REPO_ROOT}/apps/web/out"
echo "Unggah isi folder out/ ke web root server, mis.:"
echo "  rsync -av --delete out/ user@server:/var/www/rt-rw-digital/web/"
