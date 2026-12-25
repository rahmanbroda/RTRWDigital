#!/usr/bin/env bash
# ============================================================================
# RT/RW Digital — Backup harian database + file privat (PRD 13.4)
# Retensi usulan: 14 harian + 3 bulanan; salin ke lokasi off-server & enkripsi.
#
# Pemakaian (cron harian jam 02:00):
#   0 2 * * * /var/www/rt-rw-digital/deploy/backup/backup.sh >> /var/log/rt-rw-backup.log 2>&1
#
# Konfigurasi lewat environment (jangan hard-code password):
#   API_DIR   (default /var/www/rt-rw-digital/api)
#   BACKUP_DIR(default /var/backups/rt-rw-digital)
#   DB_NAME, DB_USER, DB_PASS (atau gunakan ~/.my.cnf dengan mode 600)
#   OFF_SITE_TARGET (opsional: rsync destination, mis. backup@host:/backups/rt-rw)
# ============================================================================
set -euo pipefail

API_DIR="${API_DIR:-/var/www/rt-rw-digital/api}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/rt-rw-digital}"
STAMP="$(date +%Y%m%d-%H%M%S)"
DB_NAME="${DB_NAME:-rt_rw_digital}"

mkdir -p "${BACKUP_DIR}/daily"

# 1. Database (konsisten untuk InnoDB, tanpa mengunci tabel utama)
mysqldump --single-transaction --routines --triggers --events \
  --default-character-set=utf8mb4 \
  -u "${DB_USER:-root}" ${DB_PASS:+-p"${DB_PASS}"} "${DB_NAME}" \
  | gzip -9 > "${BACKUP_DIR}/daily/db-${STAMP}.sql.gz"

# 2. File privat + .env (arsip terpisah karena berisi rahasia)
tar -czf "${BACKUP_DIR}/daily/files-${STAMP}.tar.gz" \
  -C "${API_DIR}" storage/app/private .env

# 3. Enkripsi bila ada kunci (disarankan; sesuaikan metode dengan kebijakan keamanan)
if command -v age >/dev/null 2>&1 && [[ -n "${BACKUP_AGE_RECIPIENT:-}" ]]; then
  for f in "${BACKUP_DIR}/daily/"*"${STAMP}"*; do
    age -r "${BACKUP_AGE_RECIPIENT}" -o "${f}.age" "${f}" && rm -f "${f}"
  done
fi

# 4. Salin off-server (opsional)
if [[ -n "${OFF_SITE_TARGET:-}" ]]; then
  rsync -a "${BACKUP_DIR}/daily/" "${OFF_SITE_TARGET}/"
fi

# 5. Rotasi: 14 harian, 3 bulanan (awal bulan)
find "${BACKUP_DIR}/daily" -type f -mtime +14 -delete
mkdir -p "${BACKUP_DIR}/monthly"
cp -n "${BACKUP_DIR}/daily/"*"${STAMP}"* "${BACKUP_DIR}/monthly/" 2>/dev/null || true
ls -1t "${BACKUP_DIR}/monthly" | tail -n +4 | xargs -r -I{} rm -f "${BACKUP_DIR}/monthly/{}"

echo "Backup selesai: ${STAMP}"
echo "PENTING: uji restore minimal setiap 3 bulan (PRD 13.4)."
