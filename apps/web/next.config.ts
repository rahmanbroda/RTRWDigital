import type { NextConfig } from "next";

/**
 * RT/RW Digital — Next.js Static Export (PRD 10.2)
 *
 * - `output: "export"` menghasilkan aset statis di folder `out/` saat `npm run build`.
 *   Server produksi TIDAK menjalankan Node.js; Apache/Nginx menyajikan `out/`.
 * - SSR, ISR, Server Actions, dan Middleware Next.js TIDAK digunakan.
 * - Halaman dinamis memakai query parameter, mis. `/portal/surat/detail/?id=123`.
 * - Semua logika bisnis dan otorisasi berada di Laravel REST API.
 */
const nextConfig: NextConfig = {
  output: "export",
  // Menghasilkan folder/xxx/index.html — ramah untuk Apache/Nginx tanpa rewrite.
  trailingSlash: true,
  images: {
    // Optimasi gambar Next.js butuh server; matikan untuk static export.
    unoptimized: true,
  },
  turbopack: {
    rules: {
      "*.css": {
        loaders: ["@tailwindcss/turbopack"],
        as: "*.css",
      },
    },
  },
};

export default nextConfig;

