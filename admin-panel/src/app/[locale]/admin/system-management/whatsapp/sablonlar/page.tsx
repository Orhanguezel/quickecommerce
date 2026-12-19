"use client";

import { useState } from "react";
import Image from "next/image";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { ClipboardCopy, ExternalLink, RefreshCw } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { cn } from "@/lib/utils";
import { useBaseService } from "@/modules/core/base.service";
import { eventLabels, templateStatusLabels, useWhatsappStatus, WHATSAPP_API, type TemplateInventory } from "../whatsapp-data";

type Draft = {
  event: string;
  name: string;
  body: string;
  revision: string;
  variables: { label: string; sample: string }[];
  header_image_url?: string | null;
  button?: { label: string; type: "dynamic" | "static"; url: string; example_url?: string } | null;
};
type MetaTemplate = { id: number; name: string; language: string; category: string; status: string };

const draftsKey = ["whatsapp-drafts"];
const templatesKey = ["whatsapp-templates"];
function DraftEditor({ draft, provider, manageUrl, onSave, onReload }: {
  provider: string;
  manageUrl: string;
  draft: Draft;
  onSave: (body: string) => Promise<void>;
  onReload: () => Promise<unknown>;
}) {
  const [body, setBody] = useState(draft.body);
  const [notice, setNotice] = useState("");
  const [busy, setBusy] = useState(false);
  const [conflict, setConflict] = useState(false);
  const matches = [...body.matchAll(/\{\{([1-9][0-9]*)\}\}/g)].map(match => Number(match[1]));
  const valid = !!body.trim() && matches.length === draft.variables.length &&
    matches.every((number, index) => number === index + 1) &&
    !/[{}]/.test(body.replace(/\{\{[1-9][0-9]*\}\}/g, ""));
  const { button } = draft;
  const preview = body.replace(/\{\{([1-9][0-9]*)\}\}/g, (token, number) => draft.variables[Number(number) - 1]?.sample ?? token);

  return (
    <Card>
      <CardHeader>
        <div className="flex flex-wrap items-center justify-between gap-2">
          <CardTitle className="text-lg">{eventLabels[draft.event] ?? draft.event}</CardTitle>
          <Badge variant={provider === "APPROVED" ? "default" : "outline"}>{templateStatusLabels[provider] ?? provider}</Badge>
        </div>
        <CardDescription className="break-all">{draft.name} · Türkçe · UTILITY</CardDescription>
      </CardHeader>
      <CardContent>
        {provider === "NOT_FOUND" && (
          <div className="mb-4 grid gap-2 rounded-md border bg-muted/50 p-3 text-sm">
            <p>Bu taslak için Meta’da Türkçe bir Utility şablonu oluşturun. Aynı adı ve değişken sırasını kullanın. Meta onayından sonra bu sayfada eşitleyin.</p>
            <Button asChild size="sm" variant="outline" className="w-fit">
              <a href={manageUrl} target="_blank" rel="noopener noreferrer"><ExternalLink aria-hidden className="size-4" /> WhatsApp Manager’da aç</a>
            </Button>
          </div>
        )}
        <form className="flex flex-col gap-4" onSubmit={async event => {
          event.preventDefault();
          if (!valid || busy || conflict) return;
          setBusy(true);
          setNotice("");
          try {
            await onSave(body.trim());
          } catch (error) {
            const response = (error as { response?: { status?: number } }).response;
            setConflict(response?.status === 409);
            setNotice(response?.status === 409
              ? "Taslak başka bir oturumda değişti. Güncel sürümü yükleyin."
              : "Taslak kaydedilemedi. Metni ve bağlantıyı kontrol edin.");
          } finally {
            setBusy(false);
          }
        }}>
          <div className="flex flex-col gap-2">
            <Label htmlFor="wa-draft-body">Şablon metni</Label>
            <Textarea id="wa-draft-body" rows={5} maxLength={1024} value={body} required
              aria-invalid={!valid} aria-describedby="wa-draft-variables"
              onChange={event => { setBody(event.target.value); if (!conflict) setNotice(""); }} />
            <div id="wa-draft-variables" className="flex flex-wrap gap-2 text-sm text-muted-foreground">
              {draft.variables.map(({ label }, index) => (
                <Badge variant="outline" key={label}>{`{{${index + 1}}}`} {label}</Badge>
              ))}
            </div>
            {!valid && <p role="alert" className="text-sm text-destructive">
              {!body.trim() ? "Şablon metni girin." : draft.variables.length ? "Numaralı alanları birer kez ve gösterilen sırayla kullanın." : "Bu şablon değişken içeremez."}
            </p>}
          </div>
          <section className="flex flex-col gap-2 rounded-lg bg-muted p-4" aria-labelledby="wa-draft-preview">
            <h3 id="wa-draft-preview" className="text-sm font-medium">Taslak önizlemesi</h3>
            {draft.header_image_url && (
              <Image src={draft.header_image_url} alt="Sportoonline WhatsApp başlığı" width={320} height={320}
                unoptimized className="h-auto max-w-full rounded-lg" />
            )}
            <p className="whitespace-pre-wrap break-words rounded-lg bg-primary/10 p-3 text-sm">{preview}</p>
          </section>
          <section className="grid gap-2 rounded-lg border p-4 text-sm" aria-label="Meta düğme ayarı">
            <h3 className="font-medium">Meta başlık ve düğme ayarı</h3>
            {draft.header_image_url && (
              <p>Başlık türü Görsel. <a href={draft.header_image_url} className="underline" target="_blank" rel="noopener noreferrer">Başlık görselini aç</a></p>
            )}
            {button ? (
              <>
                <p>İnternet sitesini ziyaret et → {button.type === "dynamic" ? "Dinamik" : "Sabit"} → {button.label}</p>
                <dl className="grid gap-2">
                  <div>
                    <dt className="text-muted-foreground">İnternet sitesi URL’si</dt>
                    <dd><code className="break-all">{button.url}</code></dd>
                  </div>
                  {button.example_url && (
                    <div>
                      <dt className="text-muted-foreground">Örnek internet adresi (URL)</dt>
                      <dd><a href={button.example_url} target="_blank" rel="noopener noreferrer" className="break-all underline">{button.example_url}</a></dd>
                    </div>
                  )}
                </dl>
              </>
            ) : <p>Düğme gerekmez.</p>}
            {button?.type === "dynamic" && (
              <p className="text-muted-foreground">Başlığı boş bırakın veya metin başlığı kullanın. Düğmedeki değişkeni mesaj metnindeki değişkenlerden ayrı girin.</p>
            )}
          </section>
          <div className="flex flex-wrap justify-end gap-2">
            {conflict && <Button type="button" variant="outline" onClick={() => void onReload()}>Güncel taslağı yükle</Button>}
            <Button type="button" variant="outline" className="gap-2" disabled={!valid} onClick={async () => {
              try {
                await navigator.clipboard.writeText(body.trim());
                setNotice("Şablon metni kopyalandı.");
              } catch {
                setNotice("Metin kopyalanamadı.");
              }
            }}><ClipboardCopy data-icon="inline-start" /> Metni kopyala</Button>
            {provider === "NOT_FOUND" && <Button type="button" variant="outline" className="gap-2" disabled={!valid} onClick={async () => {
              const samples = draft.variables.map(({ label, sample }, index) => `{{${index + 1}}} ${label} — ${sample}`);
              try {
                await navigator.clipboard.writeText([
                  `Ad: ${draft.name}`, "Kategori: Utility", "Dil: Türkçe (tr)", "", body.trim(),
                  ...(samples.length ? ["", "Örnek değişkenler", ...samples] : []),
                  "",
                  draft.header_image_url ? `Başlık: Görsel · ${draft.header_image_url}` : "Başlık: Boş veya sabit metin",
                  ...(button ? [
                    "Eylem türü: İnternet sitesini ziyaret et",
                    `Düğme metni: ${button.label}`,
                    `URL türü: ${button.type === "dynamic" ? "Dinamik" : "Sabit"}`,
                    `İnternet sitesi URL’si: ${button.url}`,
                    ...(button.example_url ? [`Örnek internet adresi (URL): ${button.example_url}`] : []),
                  ] : ["Düğme: Gerekmez"]),
                ].join("\n"));
                setNotice("Meta başvuru bilgileri kopyalandı.");
              } catch {
                setNotice("Başvuru bilgileri kopyalanamadı.");
              }
            }}><ClipboardCopy data-icon="inline-start" /> Meta bilgilerini kopyala</Button>}
            <Button type="submit" disabled={busy || conflict || !valid || body.trim() === draft.body}>
              {busy ? "Kaydediliyor…" : "Taslağı kaydet"}
            </Button>
          </div>
          {notice && <p role="status" className="text-sm">{notice}</p>}
        </form>
      </CardContent>
    </Card>
  );
}

export default function WhatsappTemplatesPage() {
  const status = useWhatsappStatus();
  const api = useBaseService<unknown>(WHATSAPP_API).getAxiosInstance();
  const cache = useQueryClient();
  const [selected, setSelected] = useState<string>();
  const [notice, setNotice] = useState("");
  const enabled = !!status.data?.configured;
  const drafts = useQuery({
    queryKey: draftsKey, enabled,
    queryFn: async () => (await api.get<{ data: Draft[] }>(`${WHATSAPP_API}/template-drafts`)).data.data,
  });
  const templates = useQuery({
    queryKey: templatesKey, enabled,
    queryFn: async () => (await api.get<{ data: MetaTemplate[]; inventory: TemplateInventory }>(`${WHATSAPP_API}/templates`)).data,
  });
  const sync = useMutation({
    mutationFn: async () => (await api.post<{ data: MetaTemplate[]; inventory: TemplateInventory }>(`${WHATSAPP_API}/templates`)).data,
    onSuccess: data => {
      cache.setQueryData(templatesKey, data);
      void cache.invalidateQueries({ queryKey: ["whatsapp-status"] });
      void cache.invalidateQueries({ queryKey: ["whatsapp-thread"] });
      setNotice("Meta şablonları eşitlendi.");
    },
    onError: () => setNotice("Meta şablonları eşitlenemedi."),
  });

  if (status.isPending) return <p className="rounded-xl border bg-card p-5">Şablonlar yükleniyor…</p>;
  if (status.isError) return <p role="alert" className="rounded-xl border bg-card p-5">Şablon yönetimi yüklenemedi. Yönetim yetkisini kontrol edin.</p>;
  if (!enabled) return <p className="rounded-xl border bg-card p-5">Şablonları yönetmek için Ayarlar sekmesinden hesabı bağlayın.</p>;

  const current = drafts.data?.find(item => item.event === selected) ?? drafts.data?.[0];
  const inventory = templates.data?.inventory ?? status.data?.template_inventory;
  const providerStatus = (event: string) => inventory?.statuses[event] ?? "UNSYNCED";
  const manageUrl = `https://business.facebook.com/wa/manage/message-templates/?waba_id=${encodeURIComponent(status.data?.connection?.business_account_id ?? "")}`;
  const managedNames = new Set(drafts.data?.map(item => item.name));
  const otherTemplates = templates.data?.data.filter(item => item.status !== "NOT_FOUND" && (!managedNames.has(item.name) || item.language !== "tr"));

  return (
    <div className="flex flex-col gap-4">
      <Card>
        <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div className="flex flex-col gap-1">
            <CardTitle className="text-lg">Mesaj şablonları</CardTitle>
            <CardDescription>Taslak kaydetmek metni panelde saklar. WhatsApp Manager başvuruları Meta’da incelenir. Eşitleme mevcut Meta durumlarını getirir.</CardDescription>
          </div>
          <Button type="button" variant="outline" className="gap-2" disabled={sync.isPending} onClick={() => { setNotice(""); sync.mutate(); }}>
            <RefreshCw data-icon="inline-start" /> Meta’dan eşitle
          </Button>
        </CardHeader>
        {(notice || templates.isError) && (
          <CardContent>
            {notice && <p role={sync.isError ? "alert" : "status"} className="text-sm">{notice}</p>}
            {templates.isError && <p role="alert" className="text-sm">Meta durumları yüklenemedi.</p>}
          </CardContent>
        )}
      </Card>
      {drafts.isError && <p role="alert" className="rounded-xl border bg-card p-5">Şablon taslakları yüklenemedi.</p>}
      {drafts.isPending && <p className="rounded-xl border bg-card p-5">Taslaklar yükleniyor…</p>}
      {current && (
        <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,0.9fr)_minmax(0,1.3fr)]">
          <Card>
            <CardHeader><CardTitle className="text-base">Sipariş ve destek şablonları</CardTitle></CardHeader>
            <CardContent className="flex flex-col gap-1">
              {drafts.data?.map(item => {
                const provider = providerStatus(item.event);
                return (
                  <button key={item.event} type="button" aria-pressed={item.event === current.event}
                    className={cn("flex min-w-0 items-center justify-between gap-2 rounded-md px-3 py-3 text-left",
                      item.event === current.event ? "bg-primary/10" : "hover:bg-muted")}
                    onClick={() => { setSelected(item.event); setNotice(""); }}>
                    <span className="text-sm font-medium">{eventLabels[item.event] ?? item.event}</span>
                    <Badge variant={provider === "APPROVED" ? "default" : "outline"} className="shrink-0 whitespace-nowrap">
                      {templateStatusLabels[provider] ?? provider}
                    </Badge>
                  </button>
                );
              })}
              {!!otherTemplates?.length && (
                <details className="mt-2 rounded-md border p-3 text-sm">
                  <summary className="cursor-pointer font-medium">Diğer Meta şablonları ({otherTemplates.length})</summary>
                  <ul className="mt-2 flex flex-col gap-2">
                    {otherTemplates.map(item => <li key={item.id} className="break-all text-muted-foreground">{item.name} · {item.language} · {templateStatusLabels[item.status] ?? item.status}</li>)}
                  </ul>
                </details>
              )}
            </CardContent>
          </Card>
          <DraftEditor key={current.revision + current.event} draft={current} provider={providerStatus(current.event)} manageUrl={manageUrl}
            onReload={() => drafts.refetch()}
            onSave={async body => {
              const { data } = await api.put<{ data: Draft }>(`${WHATSAPP_API}/template-drafts/${current.event}`, { body, revision: current.revision });
              cache.setQueryData<Draft[]>(draftsKey, previous => previous?.map(item => item.event === current.event ? data.data : item));
              setNotice("Taslak kaydedildi.");
            }} />
        </div>
      )}
    </div>
  );
}
