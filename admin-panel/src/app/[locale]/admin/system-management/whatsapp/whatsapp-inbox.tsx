"use client";

import { useEffect, useRef, useState } from "react";
import { ArrowDownLeft, ArrowUpRight, Inbox, Mail, MessageCircle, RefreshCw, Search } from "lucide-react";
import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { useBaseService } from "@/modules/core/base.service";
import { WhatsappConversation, type Thread } from "./whatsapp-conversation";
import { messageStatuses, WHATSAPP_API } from "./whatsapp-data";
import styles from "./whatsapp.module.css";

const filters = [
  { value: "all", label: "Tüm konuşmalar", icon: Inbox },
  { value: "unread", label: "Okunmamış", icon: Mail },
  { value: "inbound", label: "Gelen", icon: ArrowDownLeft },
  { value: "outbound", label: "Gönderilen", icon: ArrowUpRight },
] as const;

type View = (typeof filters)[number]["value"];
type InboxPage = { data: Thread[]; last_page: number; counts: Record<View, number> };

const day = new Intl.DateTimeFormat("tr-TR", { dateStyle: "short" });
const time = new Intl.DateTimeFormat("tr-TR", { timeStyle: "short" });

function listTime(date: string) {
  const value = new Date(date);
  return day.format(value) === day.format(new Date()) ? time.format(value) : day.format(value);
}

export default function WhatsappInbox({ ready, accountPhone }: { ready: boolean; accountPhone: string | null }) {
  const api = useBaseService<unknown>(WHATSAPP_API).getAxiosInstance();
  const cache = useQueryClient();
  const [view, setView] = useState<View>("all");
  const [input, setInput] = useState("");
  const [search, setSearch] = useState("");
  const [page, setPage] = useState(1);
  const [selection, setSelection] = useState<Thread | null>(null);
  const [mobileOpen, setMobileOpen] = useState(false);
  const list = useRef<HTMLDivElement>(null);
  const activeRow = useRef<HTMLButtonElement>(null);
  const back = useRef<HTMLButtonElement>(null);

  useEffect(() => {
    const timer = window.setTimeout(() => {
      setSearch(input.trim());
      setPage(1);
    }, 250);
    return () => window.clearTimeout(timer);
  }, [input]);

  const inbox = useQuery({
    queryKey: ["whatsapp-inbox", view, search, page],
    queryFn: async ({ signal }) => (await api.get<InboxPage>(`${WHATSAPP_API}/inbox`, {
      params: { view, search, page }, signal,
    })).data,
    refetchInterval: 15000,
    placeholderData: (previous) => previous,
  });
  const selected = inbox.data?.data.find(thread => thread.key === selection?.key) ?? selection;

  useEffect(() => {
    const last = inbox.data?.last_page;
    if (!inbox.isPlaceholderData && last && page > last) setPage(last);
  }, [inbox.data?.last_page, inbox.isPlaceholderData, page]);

  useEffect(() => {
    if (mobileOpen && window.matchMedia("(max-width: 767px)").matches) back.current?.focus();
  }, [mobileOpen]);

  return (
    <section aria-labelledby="whatsapp-inbox-heading" className="min-w-0 overflow-hidden rounded-xl border bg-card text-card-foreground shadow-sm">
      <div className="flex flex-wrap items-center justify-between gap-3 border-b px-4 py-3 sm:px-5">
        <h2 id="whatsapp-inbox-heading" className="flex items-center gap-2 text-lg font-semibold">
          <Inbox aria-hidden className="size-5 text-primary" /> Gelen kutusu
        </h2>
        <div className="flex w-full min-w-0 gap-2 sm:w-auto">
          <div className="relative min-w-0 flex-1 sm:w-72">
            <Search aria-hidden className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
            <input type="search" aria-label="İsim veya telefon ara" placeholder="İsim veya telefon ara" value={input} maxLength={80}
              onChange={event => setInput(event.target.value)}
              className="h-9 w-full rounded-md border bg-background pl-9 pr-3 text-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary" />
          </div>
          <Button type="button" variant="outline" size="icon" className="size-9 shrink-0" aria-label="Gelen kutusunu yenile"
            disabled={inbox.isFetching} onClick={() => {
              void inbox.refetch();
              if (selected) void cache.invalidateQueries({ queryKey: ["whatsapp-thread", selected.key] });
            }}>
            <RefreshCw aria-hidden className="size-4" />
          </Button>
        </div>
      </div>
      <div className={cn(styles.inboxGrid, mobileOpen && styles.mobileConversation)}>
        <nav className={cn(styles.views, mobileOpen && "hidden md:flex")} aria-label="Konuşma görünümleri">
          {filters.map(({ value, label, icon: Icon }) => (
            <button type="button" key={value} aria-pressed={view === value}
              onClick={() => { setView(value); setPage(1); list.current?.scrollTo(0, 0); }}
              className={cn(styles.view, view === value && styles.activeView)}>
              <Icon aria-hidden className="size-4 shrink-0" />
              <span>{label}</span>
              {inbox.data && <span className="tabular-nums">{inbox.data.counts[value]}</span>}
            </button>
          ))}
        </nav>
        <div className={cn("min-h-0 min-w-0 flex-col border-r", mobileOpen ? "hidden md:flex" : "flex")}>
          <div ref={list} className="min-h-0 flex-1 overflow-y-auto" aria-busy={inbox.isPlaceholderData}>
            {inbox.isPending && <p className={styles.listNotice}>Konuşmalar yükleniyor…</p>}
            {inbox.isError && <p role="alert" className={styles.listNotice}>Konuşmalar yüklenemedi. Gelen kutusu erişimini kontrol edin.</p>}
            {inbox.data?.data.length === 0 && <p className={styles.listNotice}>{search ? "Aramaya uygun konuşma bulunamadı." : "Bu görünümde konuşma yok."}</p>}
            {inbox.data?.data.map(thread => {
              const active = selected?.key === thread.key;
              return (
                <button key={thread.key} ref={active ? activeRow : undefined} type="button" aria-pressed={active}
                  className={cn(styles.thread, active && styles.activeThread)}
                  onClick={() => { setSelection(thread); setMobileOpen(true); }}>
                  <span className={styles.avatar} aria-hidden>
                    {thread.name ? thread.name.split(/\s+/).slice(0, 2).map(word => word[0]).join("").toLocaleUpperCase("tr") : <MessageCircle className="size-4" />}
                  </span>
                  <span className="grid min-w-0 flex-1 gap-1">
                    <span className="flex min-w-0 items-baseline justify-between gap-2">
                      <span className="truncate text-sm font-semibold">{thread.name || thread.phone}</span>
                      <time className="shrink-0 text-[11px] tabular-nums text-muted-foreground" dateTime={thread.created_at}>{listTime(thread.created_at)}</time>
                    </span>
                    <span className="flex min-w-0 items-center justify-between gap-2">
                      <span className="truncate text-xs text-muted-foreground">{thread.preview}</span>
                      {thread.unread > 0 ? <span className={styles.unread} aria-label={`${thread.unread} okunmamış mesaj`}>{thread.unread}</span>
                        : thread.direction === "outbound" && <span className="shrink-0 rounded-full border px-1.5 text-[10px] text-muted-foreground">{messageStatuses[thread.status] ?? thread.status}</span>}
                    </span>
                  </span>
                </button>
              );
            })}
          </div>
          {(inbox.data?.last_page ?? 1) > 1 && (
            <div className="flex items-center justify-between gap-1 border-t p-2 text-xs">
              <Button type="button" variant="ghost" size="sm" disabled={page <= 1 || inbox.isPlaceholderData}
                onClick={() => { setPage(page - 1); list.current?.scrollTo(0, 0); }}>Önceki</Button>
              <span>{page} / {inbox.data?.last_page}</span>
              <Button type="button" variant="ghost" size="sm" disabled={page >= (inbox.data?.last_page ?? 1) || inbox.isPlaceholderData}
                onClick={() => { setPage(page + 1); list.current?.scrollTo(0, 0); }}>Sonraki</Button>
            </div>
          )}
        </div>
        <div className={cn("min-h-0 min-w-0 flex-col bg-card", mobileOpen ? cn("flex", styles.mobilePane) : "hidden md:flex")}>
          {selected ? (
            <WhatsappConversation key={selected.key} thread={selected} anchor={selection?.id ?? selected.id}
              mobileOpen={mobileOpen} ready={ready} accountPhone={accountPhone} back={back}
              onBack={() => { setMobileOpen(false); requestAnimationFrame(() => activeRow.current?.focus()); }} />
          ) : (
            <div className={cn(styles.chat, "grid flex-1 place-content-center justify-items-center gap-2 p-6 text-center text-sm text-muted-foreground")}>
              <MessageCircle aria-hidden className="size-8 text-primary" />
              <p>Mesaj geçmişini görmek için bir konuşma seçin.</p>
            </div>
          )}
        </div>
      </div>
    </section>
  );
}
