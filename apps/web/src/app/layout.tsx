import type { Metadata, Viewport } from "next";
import { Inter } from "next/font/google";
import { AuthProvider } from "@/providers/auth-provider";
import "./globals.css";

const inter = Inter({
  variable: "--font-sans",
  subsets: ["latin"],
  display: "swap",
});

export const metadata: Metadata = {
  title: {
    default: "RT/RW Digital",
    template: "%s | RT/RW Digital",
  },
  description:
    "Sistem informasi manajemen dan pelayanan masyarakat tingkat RT/RW: data warga, iuran, kas RT dan kas RW, surat pengantar, artikel, kegiatan, ronda, aduan, dan informasi publik.",
  applicationName: "RT/RW Digital",
  manifest: "/manifest.webmanifest",
};

export const viewport: Viewport = {
  themeColor: "#155EEF",
  width: "device-width",
  initialScale: 1,
};

export default function RootLayout({ children }: LayoutProps<"/">) {
  return (
    <html lang="id" className={`${inter.variable} h-full antialiased`}>
      <body className="flex min-h-full flex-col">
        <AuthProvider>{children}</AuthProvider>
      </body>
    </html>
  );
}