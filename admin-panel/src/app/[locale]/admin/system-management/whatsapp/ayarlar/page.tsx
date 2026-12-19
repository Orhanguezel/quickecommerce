"use client";

import Image from "next/image";

import { useState, type FormEvent } from "react";
import Link from "next/link";
import { useLocale } from "next-intl";
import { Check, FileText, RefreshCw } from "lucide-react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Switch } from "@/components/ui/switch";
import { Textarea } from "@/components/ui/textarea";
import { useBaseService } from "@/modules/core/base.service";
import { eventLabels, templateStatusLabels, useWhatsappStatus, WHATSAPP_API, type Connection, type WhatsappStatus } from "../whatsapp-data";

import styles from "../whatsapp.module.css";

const accountFields = [
  { name: "business_account_id", label: "WhatsApp işletme hesabı ID", secret: false },
  { name: "phone_number_id", label: "Telefon numarası ID", secret: false },
  { name: "access_token", label: "Erişim anahtarı", secret: true },
  { name: "app_secret", label: "Uygulama gizli anahtarı", secret: true },
] as const;

const feedback: Record<string, string> = {
  connect: "Meta hesabı bağlandı. Webhook bağlantısını kurabilirsiniz.",
  subscribe: "Webhook bağlantısı kuruldu.",
  settings: "Bildirim ayarları kaydedildi.",
  "test-send": "Test mesajı gönderim kuyruğuna alındı.",
};

const dateFormat = new Intl.DateTimeFormat("tr-TR", { dateStyle: "short", timeStyle: "short", timeZone: "Europe/Istanbul" });

type Change = { path: string; body?: Record<string, unknown> };
type Update = (change: Change, after?: () => void) => void;

function SettingsForm({ status, connection, saving, update }: { status: WhatsappStatus; connection: Connection; saving: boolean; update: Update }) {
  const [selected, setSelected] = useState(connection.enabled_events);
  const [editPilot, setEditPilot] = useState(false);
  const [away, setAway] = useState(connection.out_of_hours_enabled);
  const events = Object.keys(status.events);

  function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const fields = new FormData(event.currentTarget);
    update({ path: "settings", body: {
      enabled: fields.has("enabled"),
      pilot_mode: fields.has("pilot_mode"),
      ...(editPilot ? { pilot_numbers: String(fields.get("pilot_numbers") ?? "").split(/[\n,]+/).map(item => item.trim()).filter(Boolean) } : {}),
      enabled_events: selected,
      out_of_hours_enabled: away,
      out_of_hours_text: fields.get("out_of_hours_text"),
      office_start: Number(fields.get("office_start")),
      office_end: Number(fields.get("office_end")),
    } }, () => setEditPilot(false));
  }

  return (
    <form className="grid items-start gap-4 lg:grid-cols-[minmax(0,1.55fr)_minmax(0,1fr)]" onSubmit={save}>
      <Card className="min-w-0">
        <CardHeader className="grid gap-3 p-5 pb-3 sm:grid-cols-[1fr_auto] sm:items-center">
          <div className="space-y-1">
            <CardTitle className="text-lg">Otomatik bildirimler</CardTitle>
            <CardDescription>Sipariş durumları için WhatsApp bildirimi gönderin.</CardDescription>
          </div>
          <Label className="flex items-center gap-2">
            Bildirimleri etkinleştir <Switch name="enabled" defaultChecked={connection.enabled} />
          </Label>
        </CardHeader>
        <CardContent>
          <table className="w-full table-fixed text-left text-sm">
            <thead className="bg-muted/70 text-xs text-muted-foreground">
              <tr><th scope="col" className="w-[45%] px-2 py-2 sm:px-3">Bildirim olayı</th><th scope="col" className="w-[39%] px-1 py-2 sm:px-3">Meta durumu</th><th scope="col" className="text-center">Gönderim</th></tr>
            </thead>
            <tbody className="divide-y border-b">
              {events.map(event => {
                const state = status.template_inventory?.statuses[event] ?? "UNSYNCED";
                const checked = selected.includes(event);
                return (
                  <tr key={event}>
                    <th scope="row" className="break-words px-2 py-2 font-medium sm:px-3">{eventLabels[event] ?? event}</th>
                    <td className="px-1 py-2 sm:px-3">
                      <Badge variant={state === "APPROVED" ? "default" : "secondary"} className="max-w-full whitespace-normal text-[11px]">
                        {state === "APPROVED" && <Check aria-hidden className="mr-1 size-3 shrink-0" />}
                        {templateStatusLabels[state] ?? state}
                      </Badge>
                    </td>
                    <td className="text-center">
                      <Switch aria-label={eventLabels[event] ?? event} aria-checked={checked} checked={checked}
                        disabled={!checked && state !== "APPROVED"}
                        onCheckedChange={next => setSelected(previous => next ? [...previous, event] : previous.filter(item => item !== event))} />
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
          <div className="mt-4 flex justify-end"><Button type="submit" disabled={saving}>Ayarları kaydet</Button></div>
        </CardContent>
      </Card>
      <div className="grid min-w-0 gap-4">
        <Card>
          <CardHeader className="flex-row items-start justify-between gap-3 space-y-0 p-5 pb-3">
            <div className="space-y-1">
              <CardTitle className="text-lg">Pilot alıcılar</CardTitle>
              <CardDescription>Pilot mod açıkken bildirimler yalnız listedeki numaralara gider.</CardDescription>
            </div>
            <Switch aria-label="Yalnız pilot numaralara gönder" name="pilot_mode" defaultChecked={connection.pilot_mode} />
          </CardHeader>
          <CardContent className="grid gap-3 px-5 pb-5">
            <div className="flex items-center justify-between gap-2 rounded-md border px-3 py-2 text-sm">
              Kayıtlı pilot alıcı <strong>{status.pilot_number_count}</strong>
            </div>
            <Button type="button" className="justify-self-start" variant="outline" aria-expanded={editPilot}
              onClick={() => setEditPilot(!editPilot)}>{editPilot ? "Pilot listesini değiştirmekten vazgeç" : "Pilot listesini değiştir"}</Button>
            {editPilot && (
              <div className="grid gap-2">
                <Label htmlFor="wa-pilot-numbers">Yeni pilot listesi</Label>
                <Textarea id="wa-pilot-numbers" name="pilot_numbers" rows={2} placeholder="+90…, +49…" aria-describedby="wa-pilot-help" />
                <p id="wa-pilot-help" className="text-xs text-muted-foreground">Numaraları satır veya virgülle ayırın. Boş listeyi kaydetmek kayıtlı numaraları temizler.</p>
              </div>
            )}
          </CardContent>
        </Card>
        <Card>
          <details className="p-5">
            <summary className="cursor-pointer font-semibold">Mesai dışında yanıt <span className="ml-1 text-xs font-normal text-muted-foreground">{away ? "Açık" : "Kapalı"}</span></summary>
            <div className="mt-4 grid gap-3">
              <Label className="flex items-center justify-between gap-3">
                Mesai dışında günde bir otomatik yanıt gönder <Switch checked={away} onCheckedChange={setAway} />
              </Label>
              <Label htmlFor="wa-away-text">Yanıt metni</Label>
              <Textarea id="wa-away-text" name="out_of_hours_text" maxLength={1000} defaultValue={connection.out_of_hours_text ?? ""} required={away} />
              <div className="grid grid-cols-2 gap-3">
                <Label className="grid gap-2">Başlangıç
                  <Input name="office_start" type="number" min={0} max={23} defaultValue={connection.office_start} required />
                </Label>
                <Label className="grid gap-2">Bitiş
                  <Input name="office_end" type="number" min={1} max={24} defaultValue={connection.office_end} required />
                </Label>
              </div>
              <p className="text-xs text-muted-foreground">Türkiye saati. 09–18 aralığı 09.00–18.00 anlamına gelir.</p>
            </div>
          </details>
        </Card>
      </div>
    </form>
  );
}

type PilotPreview = { recipient_masked: string; approved: boolean; pilot_allowed: boolean; enabled: boolean; body: string | null; button_url?: string | null; button_label?: string | null; header_image_url?: string | null };

function PilotSend({ status, sending, update }: { status: WhatsappStatus; sending: boolean; update: Update }) {
  const api = useBaseService<unknown>(WHATSAPP_API).getAxiosInstance();
  const events = Object.keys(status.events).filter(event => status.template_inventory?.statuses[event] === "APPROVED");
  const drafts = useQuery({
    queryKey: ["whatsapp-drafts"],
    enabled: events.length > 0,
    queryFn: async () => (await api.get<{ data: { event: string; variables: { label: string; sample: string }[] }[] }>(
      `${WHATSAPP_API}/template-drafts`
    )).data.data,
  });
  const [chosen, setChosen] = useState("");
  const eventName = events.includes(chosen) ? chosen : events[0];
  const fields = drafts.data?.find(draft => draft.event === eventName)?.variables;
  const [preview, setPreview] = useState<PilotPreview | null>(null);
  const [confirmed, setConfirmed] = useState(false);
  const [previewError, setPreviewError] = useState(false);
  const pendingRequest = useMutation({
    mutationFn: async (body: Record<string, unknown>) => (await api.post<PilotPreview>(`${WHATSAPP_API}/preview`, body)).data,
    onSuccess: setPreview,
    onError: () => setPreviewError(true),
  });
  const eligible = Boolean(preview?.approved && preview?.pilot_allowed && preview?.enabled);
  const busy = pendingRequest.isPending || sending;

  return (
    <Card>
      <details className="p-5">
        <summary className="cursor-pointer font-semibold">Pilot gönderim</summary>
        {!eventName ? <p className="mt-2 text-sm text-muted-foreground">Pilot gönderim için Meta onaylı bir sipariş şablonu gerekir.</p> : (
          <form className="mt-4 grid gap-3" onChange={() => { setPreview(null); setPreviewError(false); }} onSubmit={event => {
            event.preventDefault();
            const form = event.currentTarget;
            const fields = new FormData(form);
            const body = { event: eventName, phone: fields.get("phone"), parameters: fields.getAll("parameter") };
            setPreviewError(false);
            if (((event.nativeEvent as SubmitEvent).submitter as HTMLButtonElement | null)?.value === "send") {
              if (eligible && confirmed) update({ path: "test-send", body: { ...body, request_id: crypto.randomUUID(), confirmed } },
                () => { form.reset(); setConfirmed(false); setPreview(null); });
              return;
            }
            setConfirmed(false);
            pendingRequest.mutate(body);
          }}>
            <div className="grid gap-3 sm:grid-cols-2">
              <Label className="grid gap-2">Olay
                <select className="h-10 rounded-md border bg-background px-3" disabled={busy} value={eventName} onChange={event => setChosen(event.target.value)}>
                  {events.map(event => <option key={event} value={event}>{eventLabels[event] ?? event}</option>)}
                </select>
              </Label>
              <Label className="grid gap-2">Pilot numarası<Input name="phone" type="tel" readOnly={busy} required /></Label>
              {Array.from({ length: status.events[eventName]?.parameters ?? 0 }, (_, index) => (
                <Label key={`${eventName}-${index}`} className="grid gap-2">{fields?.[index]?.label ?? `Şablon alanı ${index + 1}`}
                  <Input name="parameter" placeholder={fields?.[index]?.sample} readOnly={busy} maxLength={200} required />
                </Label>
              ))}
            </div>
            {preview && <div role="status" className="grid gap-2 rounded-md bg-muted p-3 text-sm">
              <strong>Alıcı {preview.recipient_masked}</strong>
              {preview.header_image_url && (
                <Image src={preview.header_image_url} alt="Sportoonline WhatsApp başlığı" width={320} height={320}
                  unoptimized className="h-auto max-w-full rounded-lg" />
              )}
              {preview.body && <p className="whitespace-pre-wrap break-words">{preview.body}</p>}
              {preview.button_url && <a className="underline" href={preview.button_url} target="_blank" rel="noopener noreferrer">
                {preview.button_label ?? "Bağlantıyı aç"}
              </a>}
              <p>{!preview.approved ? "Şablon güncel ve onaylı olmalı." : !preview.pilot_allowed ? "Numara kayıtlı pilot listesinde yok." : !preview.enabled ? "Bildirimleri etkinleştirin." : "Pilot gönderime hazır."}</p>
            </div>}
            {previewError && <p role="alert" className="text-sm text-destructive">Önizleme oluşturulamadı. Numara ve erişim yetkisini kontrol edin.</p>}
            {eligible && <Label className="flex items-center gap-2">
              <input type="checkbox" checked={confirmed} onChange={event => { event.stopPropagation(); setConfirmed(event.target.checked); }} />
              Bu numaraya test mesajı gönderilmesini onaylıyorum.
            </Label>}
            <div className="flex flex-wrap gap-2">
              <Button type="submit" variant="outline" value="preview" disabled={busy}>Önizle</Button>
              <Button type="submit" value="send" disabled={busy || !eligible || !confirmed}>Test mesajı gönder</Button>
            </div>
          </form>
        )}
      </details>
    </Card>
  );
}

export default function WhatsappSettingsPage() {
  const api = useBaseService<unknown>(WHATSAPP_API).getAxiosInstance();
  const query = useWhatsappStatus();
  const cache = useQueryClient();
  const locale = useLocale();
  const [notice, setNotice] = useState<{ text: string; error: boolean }>();
  const mutation = useMutation({
    mutationFn: ({ path, body }: Change) => api.post<WhatsappStatus>(`${WHATSAPP_API}/${path}`, body ?? {}),
    onSuccess: ({ data }, { path }) => {
      if (path !== "test-send") {
        cache.setQueryData(["whatsapp-status"], data);
        void cache.invalidateQueries({ queryKey: ["whatsapp-inbox-status"] });
      }
      if (path === "connect") {
        for (const key of ["whatsapp-inbox", "whatsapp-thread", "whatsapp-templates", "whatsapp-drafts"]) {
          void cache.invalidateQueries({ queryKey: [key] });
        }
      }
      const connected = data.connection?.health.connected;
      const text = path === "refresh" ? connected ? "Meta bağlantısı doğrulandı." : "Meta bağlantısı doğrulanamadı. Hesap bilgilerini kontrol edin." : feedback[path];
      setNotice({ text, error: path === "refresh" && !connected });
    },
    onError: (error: { response?: { data?: { message?: string } } }) => {
      setNotice({ text: error.response?.data?.message || "İşlem tamamlanamadı. Hesap bilgilerini ve yetkinizi kontrol edin.", error: true });
    },
  });
  const update: Update = (change, after) => {
    setNotice(undefined);
    mutation.mutate(change, { onSuccess: after });
  };

  if (query.isPending) return <p className="rounded-xl border bg-card p-5">Ayarlar yükleniyor…</p>;
  if (query.isError) return <p role="alert" className="rounded-xl border bg-card p-5">Ayarlar yüklenemedi. Yönetim yetkisi gereklidir.</p>;

  const status = query.data;
  const connection = status.connection;
  const inventory = status.template_inventory?.statuses ?? {};
  const events = Object.keys(status.events);
  const approved = events.filter(event => inventory[event] === "APPROVED").length;
  const templateUrl = `/${locale}/admin/system-management/whatsapp/sablonlar`;
  const settingsKey = JSON.stringify(connection && [
    connection.business_account_id, connection.enabled, connection.pilot_mode, connection.enabled_events, connection.out_of_hours_enabled,
    connection.out_of_hours_text, connection.office_start, connection.office_end,
  ]);

  return (
    <div className={`grid gap-4 ${styles.settings}`}>
      <h2 className="text-2xl font-semibold tracking-tight">WhatsApp ayarları</h2>
      {notice && <p role={notice.error ? "alert" : "status"} className="rounded-lg border bg-card p-3 text-sm">{notice.text}</p>}
      <div className="grid gap-4 lg:grid-cols-[minmax(0,1.8fr)_minmax(0,1fr)]">
        <Card className="min-w-0">
          <CardHeader className="p-5 pb-3">
            <CardTitle className="text-lg">Hesap ve bağlantı</CardTitle>
            <CardDescription>Sportoonline’ın Meta hesabı ve webhook durumu.</CardDescription>
          </CardHeader>
          <CardContent className="grid gap-3 px-5 pb-5">
            {connection && (
              <>
                <dl className="grid grid-cols-2 gap-3 rounded-md border p-3 text-sm xl:grid-cols-4">
                  <div><dt className="text-xs text-muted-foreground">Meta hesabı</dt>
                    <dd className="mt-1"><Badge variant={connection.health.connected ? "default" : "secondary"}>{connection.health.connected ? "Bağlı" : "Kontrol gerekli"}</Badge></dd></div>
                  <div><dt className="text-xs text-muted-foreground">Telefon</dt><dd className="mt-1 break-words font-medium">{connection.health.display_phone_number || "Doğrulanmadı"}</dd></div>
                  <div><dt className="text-xs text-muted-foreground">Webhook</dt><dd className="mt-1 font-medium">{connection.subscribed ? "Etkin" : "Bağlantı bekleniyor"}</dd></div>
                  <div><dt className="text-xs text-muted-foreground">Son kontrol · TSİ</dt>
                    <dd className="mt-1 font-medium">{connection.checked_at ? dateFormat.format(new Date(connection.checked_at)) : "Yapılmadı"}</dd></div>
                </dl>
                {!status.channel_available && <p className="text-sm">WhatsApp gönderimi sistem ayarlarında kapalı.</p>}
                {connection.health.connected && connection.health.messaging_status !== "AVAILABLE" && (
                  <p className="text-sm">Meta gönderim durumu kontrol edilmeli.</p>
                )}
                <div className="flex flex-wrap gap-2">
                  <Button type="button" variant="outline" disabled={mutation.isPending} onClick={() => update({ path: "refresh" })}>
                    <RefreshCw className="mr-2" data-icon="inline-start" /> Bağlantıyı kontrol et
                  </Button>
                  {!connection.subscribed && <Button type="button" variant="outline" disabled={mutation.isPending} onClick={() => update({ path: "subscribe" })}>Webhook bağlantısını kur</Button>}
                </div>
              </>
            )}
            <details open={!connection || undefined} className="rounded-md border p-3">
              <summary className="cursor-pointer text-sm font-medium">{connection ? "Hesap ayarları" : "Hesabı bağla"}</summary>
              <form key={connection?.business_account_id} className="mt-3 grid gap-3" autoComplete="off" onSubmit={event => {
                event.preventDefault();
                const form = event.currentTarget;
                update({ path: "connect", body: Object.fromEntries(new FormData(form)) }, () => form.reset());
              }}>
                <div className="grid gap-3 sm:grid-cols-2">
                  {accountFields.map(field => (
                    <div className="grid min-w-0 gap-2" key={field.name}>
                      <Label htmlFor={`wa-${field.name}`}>{field.label}</Label>
                      <Input id={`wa-${field.name}`} name={field.name} required type={field.secret ? "password" : "text"}
                        inputMode={field.secret ? undefined : "numeric"} autoComplete={field.secret ? "new-password" : "off"}
                        defaultValue={field.secret ? undefined : connection?.[field.name as "business_account_id" | "phone_number_id"]} />
                    </div>
                  ))}
                </div>
                <p className="break-all text-xs text-muted-foreground">Webhook adresi {status.callback_url}</p>
                {connection && <p className="text-xs text-muted-foreground">Hesabı yeniden bağlamak webhook’u ve otomatik bildirimleri kapatır.</p>}
                <Button type="submit" className="justify-self-end" disabled={mutation.isPending}>Doğrula ve bağla</Button>
              </form>
            </details>
          </CardContent>
        </Card>
        <Card>
          <CardHeader className="p-5 pb-3"><CardTitle className="text-lg">Şablon hazırlığı</CardTitle></CardHeader>
          <CardContent className="grid gap-3 px-5 pb-5">
            <p className="rounded-md bg-primary/10 px-3 py-2.5 text-lg font-semibold"><span className="text-primary">{approved} / {events.length}</span> bildirim hazır</p>
            <p className="text-sm text-muted-foreground">Otomatik bildirimler için Meta onaylı ve güncel Türkçe şablon gerekir.</p>
            {status.template_inventory?.synced_at && <p className="text-xs text-muted-foreground">
              Son eşitleme · {dateFormat.format(new Date(status.template_inventory.synced_at))} TSİ
            </p>}
            <p className="text-sm">Destek talebi takibi <span className="ml-1 font-medium">{templateStatusLabels[inventory.support_followup ?? "UNSYNCED"] ?? inventory.support_followup}</span></p>
            <Button asChild size="sm" className="justify-self-start"><Link href={templateUrl}><FileText aria-hidden className="mr-1 size-4" /> Şablonları yönet</Link></Button>
          </CardContent>
        </Card>
      </div>
      {connection && (
        <>
          <SettingsForm key={settingsKey} connection={connection} status={status} saving={mutation.isPending} update={update} />
          <PilotSend status={status} sending={mutation.isPending} update={update} />
        </>
      )}
    </div>
  );
}
