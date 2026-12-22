import { AuditoriaClient } from "@/features/auditoria/auditoria-client";

export default async function AuditoriaPage({
  params,
}: {
  params: Promise<{ codigo: string }>;
}) {
  const { codigo } = await params;

  return <AuditoriaClient codigo={codigo} />;
}
