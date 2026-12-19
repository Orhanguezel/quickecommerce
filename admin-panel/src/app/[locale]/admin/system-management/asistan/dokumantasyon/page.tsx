"use client";

import { useQuery } from "@tanstack/react-query";
import { ArrowLeft } from "lucide-react";
import { Button } from "@/components/ui/button";
import { useBaseService } from "@/modules/core/base.service";
import { Link } from "@/routing";

const endpoint = "/v1/admin/assistant-mcp/guide";

function bindGuide(document: Document | null) {
  document?.addEventListener("click", async event => {
    const target = event.target as Element | null;
    const button = target?.closest<HTMLElement>("[data-copy]");
    const anchor = target?.closest<HTMLAnchorElement>('a[href^="#"]');
    if (anchor) {
      event.preventDefault();
      document.getElementById(anchor.hash.slice(1))?.scrollIntoView();
    }
    if (!button?.dataset.copy) return;

    const value = document.getElementById(button.dataset.copy)?.textContent?.trim();
    const status = document.getElementById("copy-status");
    if (!value || !status) return;

    try {
      await navigator.clipboard.writeText(value);
      status.textContent = "Kopyalandı.";
    } catch {
      status.textContent = "Metni seçerek kopyalayabilirsiniz.";
    }
  });
}

export default function AssistantGuidePage() {
  const api = useBaseService(endpoint).getAxiosInstance();
  const guide = useQuery({
    queryKey: ["assistant-private-guide"],
    queryFn: async () => (await api.get<string>(endpoint, { responseType: "text" })).data,
    gcTime: 0,
    retry: false,
  });

  return (
    <main className="mx-auto grid max-w-6xl gap-4">
      <Button asChild size="sm" variant="outline" className="w-fit">
        <Link href="/admin/system-management/asistan"><ArrowLeft aria-hidden className="size-4" />Asistan bağlantıları</Link>
      </Button>
      {guide.isPending && <p role="status" className="rounded-lg border bg-card p-4">Kurulum rehberi yükleniyor…</p>}
      {guide.isError && <p role="alert" className="rounded-lg border bg-card p-4">Kurulum rehberi açılamadı. Panel oturumunuzu ve yetkinizi kontrol edin.</p>}
      {guide.isSuccess && (
        <iframe
          title="ChatGPT ve Claude kurulum rehberi"
          sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-downloads"
          srcDoc={guide.data}
          onLoad={event => bindGuide(event.currentTarget.contentDocument)}
          className="h-[max(75vh,32rem)] w-full rounded-xl border bg-card"
        />
      )}
    </main>
  );
}
