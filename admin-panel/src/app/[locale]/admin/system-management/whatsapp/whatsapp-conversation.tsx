"use client";

import { useEffect, useLayoutEffect, useRef, useState, type FormEvent, type RefObject } from "react";
import { ArrowLeft, CheckCheck, Clock3, Download, MessageCircle, Paperclip, Send, X } from "lucide-react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { isAxiosError } from "axios";
import { Button } from "@/components/ui/button";
import { Textarea } from "@/components/ui/textarea";
import { cn } from "@/lib/utils";
import { useBaseService } from "@/modules/core/base.service";
import { messageStatuses, WHATSAPP_API } from "./whatsapp-data";
import styles from "./whatsapp.module.css";

export type Thread = {
  key: string;
  id: string;
  name: string | null;
  phone: string;
  unread: number;
  direction: "inbound" | "outbound";
  status: string;
  preview: string;
  created_at: string;
};

type Message = {
  id: string;
  direction: Thread["direction"];
  status: string;
  reason: string | null;
  created_at: string;
  body: string;
  attachment: string | null;
  order_master_id: number | null;
  unread: boolean;
};

type History = {
  data: Message[];
  before: string | null;
  reply_to: { id: string; expires_at: string } | null;
  opted_out: boolean;
  ai_pause?: {
    reason: "staff" | "requested";
    until: string;
    version: string;
    can_resume: boolean;
  } | null;
  followup: { body: string; queued: boolean } | null;
};


const reasons: Record<string, string> = {
  opted_out: "Alıcı WhatsApp iletişiminden çıktı",
  outside_pilot: "Alıcı pilot listesinde yok",
  connection_not_ready: "Hesap bağlantısı gönderime hazır değil",
  connection_changed: "WhatsApp hesabı değişti",
  event_expired: "Gönderim süresi doldu",
  followup_window_changed: "Yanıt penceresi değişti",
  conversation_window_closed: "24 saatlik yanıt penceresi kapandı",
  template_unavailable: "Şablon güncel veya onaylı değil",
  provider_delivery_failed: "Meta teslimatı onaylamadı",
};

const stamp = new Intl.DateTimeFormat("tr-TR", { dateStyle: "short", timeStyle: "short" });

function errorMessage(error: unknown, fallback: string) {
  if (isAxiosError<{ message?: string }>(error) && error.response?.status === 422) {
    return error.response.data?.message || fallback;
  }
  return fallback;
}

export function WhatsappConversation({ thread, anchor, mobileOpen, ready, accountPhone, back, onBack }: {
  thread: Thread;
  anchor: string;
  mobileOpen: boolean;
  ready: boolean;
  accountPhone: string | null;
  back: RefObject<HTMLButtonElement | null>;
  onBack: () => void;
}) {
  const api = useBaseService<unknown>(WHATSAPP_API).getAxiosInstance();
  const cache = useQueryClient();
  const [detail, setDetail] = useState(false);
  const [reply, setReply] = useState("");
  const [file, setFile] = useState<File | null>(null);
  const [notice, setNotice] = useState({ text: "", error: false });
  const [confirm, setConfirm] = useState(false);
  const [earlier, setEarlier] = useState<{ data: Message[]; before: string | null }>();
  const [clock, setClock] = useState(Date.now);
  const timeline = useRef<HTMLDivElement>(null);
  const upload = useRef<HTMLInputElement>(null);
  const scrollHeight = useRef<number | null>(null);
  const lastSeenAttempt = useRef("");
  const requestId = useRef<string | null>(null);

  const historyQuery = useQuery({
    queryKey: ["whatsapp-thread", thread.key, anchor],
    queryFn: async ({ signal }) => (await api.get<History>(`${WHATSAPP_API}/inbox/${anchor}`, { signal })).data,
    refetchInterval: 10000,
  });
  const history = historyQuery.data;
  const refresh = () => {
    void cache.invalidateQueries({ queryKey: ["whatsapp-inbox"] });
    void cache.invalidateQueries({ queryKey: ["whatsapp-thread", thread.key] });
  };

  const action = useMutation({
    mutationFn: ({ path, data }: { path: string; data?: Record<string, unknown> | FormData }) =>
      api.post<{ existing?: boolean }>(`${WHATSAPP_API}/${path}`, data ?? {}),
    onSuccess: refresh,
  });
  const older = useMutation({
    mutationFn: async (before: string) => (await api.get<History>(`${WHATSAPP_API}/inbox/${anchor}`, { params: { before } })).data,
    onSuccess: (page) => {
      scrollHeight.current = timeline.current?.scrollHeight ?? null;
      setEarlier(previous => ({ data: [...(previous?.data ?? []), ...page.data], before: page.before }));
    },
  });

  const target = history?.reply_to;
  const expiresAt = target?.expires_at;
  const remaining = expiresAt ? Date.parse(expiresAt) - clock : 0;
  const windowOpen = remaining > 0;
  const canSend = ready && windowOpen && !history?.opted_out;
  const canFollowup = ready && target && !windowOpen && history?.followup && !history.followup.queued;
  const newest = history?.data[0]?.id;
  const oldest = earlier === undefined ? history?.before : earlier.before;
  const unreadIds = history?.data.filter(message => message.unread).map(message => message.id).join(",") ?? "";
  const historyIds = new Set(history?.data.map(message => message.id));
  const messages = [...(history?.data ?? []), ...(earlier?.data.filter(message => !historyIds.has(message.id)) ?? [])].reverse();
  const maxLength = file ? 1024 : 4096;

  useEffect(() => {
    if (!expiresAt) return;
    const update = () => setClock(Date.now());
    update();
    const timer = window.setInterval(update, 1000 * 30);
    const expiration = Date.parse(expiresAt) - Date.now();
    const expiry = expiration > 0 ? window.setTimeout(update, expiration) : undefined;
    window.addEventListener("focus", update);
    return () => {
      window.clearInterval(timer);
      window.clearTimeout(expiry);
      window.removeEventListener("focus", update);
    };
  }, [expiresAt]);

  useLayoutEffect(() => {
    const panel = timeline.current;
    if (panel && !detail) panel.scrollTop = panel.scrollHeight;
  }, [newest, detail, mobileOpen]);

  useLayoutEffect(() => {
    const panel = timeline.current;
    if (panel && scrollHeight.current !== null) {
      panel.scrollTop += panel.scrollHeight - scrollHeight.current;
      scrollHeight.current = null;
    }
  }, [earlier]);

  useEffect(() => {
    if (!unreadIds || detail) return;
    const markVisible = () => {
      if (!document.hasFocus() || document.visibilityState !== "visible"
        || !timeline.current?.getClientRects().length || lastSeenAttempt.current === unreadIds) return;
      lastSeenAttempt.current = unreadIds;
      void api.post(`${WHATSAPP_API}/inbox/${anchor}/seen`, { ids: unreadIds.split(",") }).then(() => {
        void cache.invalidateQueries({ queryKey: ["whatsapp-inbox"] });
      }).catch(() => { if (lastSeenAttempt.current === unreadIds) lastSeenAttempt.current = ""; });
    };
    markVisible();
    window.addEventListener("focus", markVisible);
    document.addEventListener("visibilitychange", markVisible);
    return () => {
      window.removeEventListener("focus", markVisible);
      document.removeEventListener("visibilitychange", markVisible);
    };
  }, [anchor, api, cache, detail, historyQuery.dataUpdatedAt, mobileOpen, unreadIds]);

  const setFeedback = (text: string, error = false) => setNotice({ text, error });
  function clearFile() {
    setFile(null);
    if (upload.current) upload.current.value = "";
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const body = reply.trim();
    if (!target || !canSend || Date.parse(target.expires_at) <= Date.now() || action.isPending || (!body && !file) || reply.length > maxLength) return;
    const id = requestId.current ??= crypto.randomUUID();
    let data: FormData | Record<string, unknown> = { body, request_id: id };
    if (file) {
      const form = Object.assign(new FormData(), { multipart: true });
      form.set("file", file);
      form.set("caption", body);
      form.set("request_id", id);
      data = form;
    }
    setFeedback("");
    action.mutate({ path: `conversations/${target.id}/${file ? "media" : "reply"}`, data }, {
      onSuccess: () => { setReply(""); clearFile(); requestId.current = null; setFeedback("Mesaj gönderim kuyruğuna alındı."); },
      onError: error => setFeedback(errorMessage(error, "Gönderim doğrulanamadı. Bağlantıyı kontrol edin."), true),
    });
  }

  async function download(message: Message) {
    try {
      const { data } = await api.get<Blob>(`${WHATSAPP_API}/messages/${message.id}/media`, { responseType: "blob" });
      const url = URL.createObjectURL(data);
      const link = document.createElement("a");
      link.href = url;
      const extension = { "image/jpeg": ".jpg", "image/png": ".png", "application/pdf": ".pdf" }[data.type] ?? "";
      link.download = message.attachment?.includes(".") ? message.attachment : `whatsapp-ek${extension}`;
      link.click();
      window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch { setFeedback("Dosya indirilemedi.", true); }
  }

  const minutes = Math.max(1, Math.ceil(remaining / 60000));
  const windowText = windowOpen ? `Serbest yanıt süresi · ${Math.floor(minutes / 60)} sa ${minutes % 60} dk kaldı`
    : target ? "Serbest yanıt süresi doldu." : "Bu konuşmada henüz yanıtlanabilir bir müşteri mesajı yok.";
  const showDiagnostic = history?.opted_out ? "Alıcı WhatsApp iletişiminden çıktı."
    : !ready ? "WhatsApp bağlantısı gönderime hazır değil." : null;

  return (
    <>
      <header className="flex items-center gap-3 border-b px-3 py-3 sm:px-5">
        <Button type="button" ref={back} variant="ghost" size="icon" aria-label="Konuşma listesine dön" className="shrink-0 md:hidden" onClick={onBack}>
          <ArrowLeft aria-hidden className="size-5" />
        </Button>
        <span className={styles.avatar} aria-hidden><MessageCircle className="size-5" /></span>
        <div className="min-w-0 flex-1">
          <h3 className="truncate text-base font-semibold">{thread.name || thread.phone}</h3>
          {thread.name && <p className="truncate text-xs text-muted-foreground">{thread.phone}</p>}
        </div>
      </header>
      <div className="flex gap-4 border-b px-4 sm:px-5" role="group" aria-label="Konuşma bölümleri">
        {[{ info: false, label: "Konuşma" }, { info: true, label: "Bilgiler" }].map(tab => (
          <button type="button" key={tab.label} aria-pressed={detail === tab.info} onClick={() => setDetail(tab.info)}
            className={cn("border-b-2 px-1 py-2.5 text-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary",
              detail === tab.info ? "border-primary font-semibold text-primary" : "border-transparent text-muted-foreground hover:text-foreground")}>
            {tab.label}
          </button>
        ))}
      </div>
      {detail ? (
        <dl className="grid min-h-0 content-start gap-4 overflow-auto p-5 text-sm">
          <div><dt className="text-muted-foreground">Müşteri</dt><dd className="font-medium">{thread.name || "Müşteri kaydı eşleşmedi"}</dd></div>
          <div><dt className="text-muted-foreground">Telefon</dt><dd>{thread.phone}</dd></div>
          <div><dt className="text-muted-foreground">Son mesaj</dt><dd>{stamp.format(new Date(thread.created_at))} · {messageStatuses[thread.status] ?? thread.status}</dd></div>
          {history && <div><dt className="text-muted-foreground">Yanıt durumu</dt><dd>{showDiagnostic || windowText}</dd></div>}
        </dl>
      ) : (
        <>
          <div ref={timeline} aria-label="Mesaj geçmişi" className={cn(styles.chat, "min-h-0 flex-1 overflow-y-auto overscroll-contain px-3 py-4 sm:px-5")}>
            {historyQuery.isPending && <p className={styles.listNotice}>Konuşma yükleniyor…</p>}
            {historyQuery.isError && <p role="alert" className={styles.listNotice}>Konuşma yüklenemedi.</p>}
            {oldest && <div className="mb-3 text-center">
              <Button type="button" size="sm" variant="outline" disabled={older.isPending} onClick={() => older.mutate(oldest)}>
                {older.isPending ? "Yükleniyor…" : "Önceki mesajları yükle"}
              </Button>
              {older.isError && <p role="alert" className="mt-1 text-xs">Önceki mesajlar yüklenemedi.</p>}
            </div>}
            <div className="flex flex-col gap-2.5">
              {messages.map(message => (
                <article key={message.id} className={cn(styles.message, "max-w-[90%] break-words rounded-xl border px-3 py-2 text-sm sm:max-w-[82%]",
                  message.direction === "inbound" ? cn("self-start", styles.inbound) : cn("self-end", styles.outbound))}>
                  {message.order_master_id && <div className="mb-1 text-xs font-medium text-muted-foreground">Sipariş nº {message.order_master_id}</div>}
                  <p className="whitespace-pre-wrap [overflow-wrap:anywhere]">{message.body}</p>
                  {message.attachment && (message.direction === "inbound"
                    ? <button type="button" className="mt-1 inline-flex items-center gap-1 text-xs underline" onClick={() => void download(message)}>
                        <Download aria-hidden className="size-3.5" /> {message.attachment}
                      </button>
                    : <p className="mt-1 text-xs">{message.attachment}</p>)}
                  <div className="mt-1 flex flex-wrap items-center justify-end gap-x-1.5 text-[11px] text-muted-foreground">
                    <time dateTime={message.created_at}>{stamp.format(new Date(message.created_at))}</time>
                    {message.direction === "outbound" && (
                      <span className={cn("inline-flex items-center gap-1", message.status === "read" && "text-primary")}>
                        {["delivered", "read"].includes(message.status) && <CheckCheck aria-hidden className="size-3.5" />}
                        {messageStatuses[message.status] ?? message.status}
                      </span>
                    )}
                  </div>
                  {message.direction === "outbound" && message.reason && reasons[message.reason] && (
                    <p className="mt-1 text-xs text-muted-foreground">{reasons[message.reason]}</p>
                  )}
                  {message.direction === "outbound" && message.status === "failed" && ready && ["4", "17", "32", "613", "130429", "131056"].includes(message.reason ?? "") && (
                    <button type="button" className="mt-1 text-xs underline" disabled={action.isPending}
                      onClick={() => action.mutate({ path: `messages/${message.id}/retry` }, {
                        onSuccess: () => setFeedback("Mesaj yeniden gönderim kuyruğuna alındı."),
                        onError: error => setFeedback(errorMessage(error, "Bu mesaj yeniden gönderilemiyor."), true),
                      })}>Yeniden dene</button>
                  )}
                </article>
              ))}
            </div>
          </div>
          {history && (
            <form className="grid shrink-0 gap-2 border-t bg-card p-3 sm:px-4" onSubmit={submit}>
              {history.ai_pause && (
                <div className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-amber-500/30 bg-amber-500/10 p-2.5 text-xs">
                  <div className="min-w-0 flex-1 basis-52">
                    <p className="font-semibold">Bu konuşmada otomatik yanıt duraklatıldı</p>
                    <p>{history.ai_pause.reason === "staff" ? "Temsilci yanıt verdi." : "Müşteri temsilci istedi."} Temsilci önceliği {stamp.format(new Date(history.ai_pause.until))} itibarıyla sona erecek.</p>
                  </div>
                  {ready && !history.opted_out && history.ai_pause.can_resume && (
                    <Button type="button" size="sm" disabled={action.isPending} onClick={() => {
                      setFeedback("");
                      action.mutate({ path: `inbox/${anchor}/resume-ai`, data: { version: history.ai_pause?.version } }, {
                        onSuccess: () => setFeedback("Yapay zekâ yeni mesajları yanıtlayacak. Önceki mesajlara yanıt gönderilmedi."),
                        onError: error => { refresh(); setFeedback(errorMessage(error, "Devir yapılamadı. Konuşmayı kontrol edin."), true); },
                      });
                    }}>Yapay zekâya devret</Button>
                  )}
                </div>
              )}
              <div className={cn("flex flex-wrap items-center justify-between gap-2 rounded-md border px-2.5 py-2 text-xs",
                canSend ? "bg-primary/5 text-primary" : "bg-amber-500/10 text-foreground")}>
                <span className="inline-flex items-center gap-1.5"><Clock3 aria-hidden className="size-4 shrink-0" />
                  {showDiagnostic || windowText}
                </span>
                {canFollowup && !confirm && <Button type="button" variant="outline" size="sm" onClick={() => setConfirm(true)}>
                  Onaylı şablonu gönder
                </Button>}
                {!showDiagnostic && !windowOpen && target && (
                  history.followup?.queued ? <span>Destek şablonu bu pencere için işlendi.</span>
                    : !history.followup && <span>Bu konuşmada gönderilebilir bir destek şablonu yok.</span>
                )}
              </div>
              {canFollowup && confirm && (
                <div className="grid max-h-40 gap-2 overflow-auto rounded-md border p-2 text-sm">
                  <p className="whitespace-pre-wrap">{history.followup?.body}</p>
                  <div className="flex flex-wrap justify-end gap-2">
                    <Button type="button" variant="outline" size="sm" disabled={action.isPending} onClick={() => setConfirm(false)}>Vazgeç</Button>
                    <Button type="button" size="sm" disabled={action.isPending} onClick={() => {
                      setFeedback("");
                      action.mutate({ path: `inbox/${anchor}/followup`, data: { confirmed: true } }, {
                        onSuccess: response => { setConfirm(false); setFeedback(response.data.existing ? "Şablon bu görüşme için zaten kaydedildi." : "Destek şablonu gönderim kuyruğuna alındı."); },
                        onError: error => setFeedback(errorMessage(error, "Destek şablonu gönderilemedi."), true),
                      });
                    }}>Şablonu onayla ve gönder</Button>
                  </div>
                </div>
              )}
              <Textarea aria-label="WhatsApp yanıtı" placeholder="Yanıtınızı yazın…" rows={2} className="min-h-14 resize-none"
                value={reply} maxLength={maxLength} disabled={!canSend || action.isPending} onChange={event => {
                  setReply(event.target.value); requestId.current = null;
                }} />
              <div className="flex min-w-0 flex-wrap items-center gap-2">
                <input ref={upload} type="file" accept="image/jpeg,image/png,application/pdf" className="hidden"
                  onChange={event => {
                    const chosen = event.target.files?.[0];
                    if (!chosen) return;
                    if (chosen.size > 5 * 1024 * 1024 || !["image/jpeg", "image/png", "application/pdf"].includes(chosen.type)) {
                      clearFile();
                      setFeedback("En fazla 5 MB boyutunda JPEG, PNG veya PDF ekleyebilirsiniz.", true);
                      return;
                    }
                    setFile(chosen); setFeedback(""); requestId.current = null;
                  }} />
                <Button type="button" variant="outline" size="icon" className="size-9 shrink-0" aria-label="Dosya ekle (JPEG, PNG veya PDF, en fazla 5 MB)"
                  disabled={!canSend || action.isPending} onClick={() => upload.current?.click()}><Paperclip aria-hidden className="size-4" /></Button>
                {file && <span className="inline-flex min-w-0 max-w-[55%] items-center gap-1 rounded border px-2 py-1 text-xs">
                  <span className="truncate">{file.name}</span>
                  <button type="button" aria-label="Dosyayı kaldır" disabled={action.isPending} onClick={() => { clearFile(); requestId.current = null; }}><X aria-hidden className="size-3.5" /></button>
                </span>}
                <span className="text-xs tabular-nums text-muted-foreground">{reply.length}/{maxLength}</span>
                <Button type="submit" size="sm" className="ml-auto gap-2" disabled={!canSend || (!reply.trim() && !file) || reply.length > maxLength || action.isPending}>
                  <Send data-icon="inline-start" /> Gönder
                </Button>
              </div>
              {file && reply.length > maxLength && <p className="text-xs text-muted-foreground">Dosya açıklamasını 1024 karaktere kısaltın.</p>}
              {notice.text && <p role={notice.error ? "alert" : "status"} className="text-xs">{notice.text}</p>}
              <div className="text-[11px] text-muted-foreground">{accountPhone && `Gönderen ${accountPhone} · `}Alıcı {thread.phone}</div>
            </form>
          )}
        </>
      )}
    </>
  );
}
