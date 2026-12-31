import type { Metadata } from "next";
import { RegisterClaimForm } from "@/components/claims/register-claim-form";

export const metadata: Metadata = {
  title: "Daftar & Klaim KK",
};

export default function RegisterPage() {
  return (
    <main className="mx-auto flex w-full max-w-2xl flex-1 flex-col justify-center gap-6 px-4 py-10">
      <RegisterClaimForm />
    </main>
  );
}
