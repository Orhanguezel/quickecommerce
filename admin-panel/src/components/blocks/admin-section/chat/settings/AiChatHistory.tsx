"use client";

import { Button, Input } from "@/components/ui";
import { useAiChatConversationsQuery, useAiChatConversationMessagesQuery } from "@/modules/admin-section/chat/chat.action";
import { ArrowLeft, ChevronLeft, ChevronRight, MessageCircle, RefreshCw, Search, UserRound } from "lucide-react";
import { useLocale, useTranslations } from "next-intl";
import { type FormEvent, useState } from "react";

type Message = {
  id: number;
  content: string;
  role: string;
  created_at: string;
  provider?: string | null;
};

type Conversation = {
  id: number;
  customer?: { first_name: string; last_name: string; email?: string } | null;
  latest_message?: Message | null;
  messages_max_created_at?: string | null;
  updated_at: string;
  messages_count: number;
  support_notified_at?: string | null;
  whatsapp_status?: string | null;
};

const statusKey: Record<string, string> = {
  pending: "queued", retry_wait: "queued", sending: "queued", accepted: "accepted",
  sent: "sent", delivered: "delivered", read: "read",
  failed: "failed", suppressed: "failed", unknown: "unknown",
};

export default function AiChatHistory() {
  const t = useTranslations("chat_center");
  const locale = useLocale();
  const [searchText, setSearchText] = useState("");
  const [search, setSearch] = useState("");
  const [filter, setFilter] = useState("");
  const [page, setPage] = useState(1);
  const [selectedId, setSelectedId] = useState<number>();
  const [messagePage, setMessagePage] = useState(1);
  const [showDetails, setShowDetails] = useState(false);
  const { Conversations, pagination, isPending, isFetching, error, refetch } = useAiChatConversationsQuery({
    page, per_page: 15, search, filter,
  });
  const conversations = Conversations as Conversation[];
  const selected = conversations.find((row) => row.id === selectedId) ?? conversations[0];
  const {
    Messages, pagination: messagePagination, isPending: messagesLoading, error: messageError,
  } = useAiChatConversationMessagesQuery(selected?.id, { page: messagePage, per_page: 30 });
  const messages = Messages as Message[];
  const whatsappState = selected?.whatsapp_status ? statusKey[selected.whatsapp_status] ?? "unknown" : null;

  const shortDate = new Intl.DateTimeFormat(locale, { day: "numeric", month: "short", timeZone: "Europe/Istanbul" });
  const dateTime = new Intl.DateTimeFormat(locale, { dateStyle: "medium", timeStyle: "short", timeZone: "Europe/Istanbul" });
  const messageTime = new Intl.DateTimeFormat(locale, { timeStyle: "short", timeZone: "Europe/Istanbul" });
  const dateOf = (row: Conversation) => new Date(row.messages_max_created_at || row.updated_at);
  const displayName = (row: Conversation) => row.customer
    ? [row.customer.first_name, row.customer.last_name].filter(Boolean).join(" ") || t("customer")
    : t("guest");

  const changePage = (nextPage: number) => {
    setPage(nextPage);
    setSelectedId(undefined);
    setMessagePage(1);
    setShowDetails(false);
  };

  const submitSearch = (event: FormEvent) => {
    event.preventDefault();
    setSearch(searchText.trim());
    changePage(1);
  };

  return (
    <div className="grid min-w-0 overflow-hidden rounded-lg border bg-card lg:grid-cols-[minmax(19rem,0.82fr)_minmax(0,1.55fr)]">
      <section aria-label={t("conversations")} className={`${showDetails ? "hidden lg:flex" : "flex"} min-w-0 flex-col lg:border-r`}>
        <div className="space-y-3 border-b p-4">
          <div className="flex items-center justify-between gap-2">
            <h2 className="text-base font-semibold">{t("conversations")}</h2>
            <span className="text-sm text-muted-foreground">{pagination.total !== undefined && t("count", { count: pagination.total })}</span>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <form onSubmit={submitSearch} role="search" className="relative min-w-44 flex-1">
              <Input value={searchText} onChange={(event) => {
                setSearchText(event.target.value);
                if (!event.target.value && search) {
                  setSearch("");
                  changePage(1);
                }
              }} placeholder={t("search")} aria-label={t("search")} className="pr-10 text-xs" />
              <Button type="submit" variant="ghost" size="icon" aria-label={t("search_action")} className="absolute inset-y-0 right-0">
                <Search className="size-4" />
              </Button>
            </form>
            <select aria-label={t("filter")} value={filter} onChange={(event) => {
              setFilter(event.target.value);
              changePage(1);
            }} className="h-10 min-w-20 rounded-md border bg-background px-2 text-sm">
              <option value="">{t("all")}</option>
              <option value="support">{t("support")}</option>
              <option value="guest">{t("guest")}</option>
              <option value="account">{t("account")}</option>
            </select>
            <Button type="button" variant="outline" size="icon" disabled={isFetching} onClick={() => refetch()} aria-label={t("refresh")}>
              <RefreshCw className={`size-4 ${isFetching ? "motion-safe:animate-spin" : ""}`} />
            </Button>
          </div>
        </div>

        <div className="max-h-[34rem] min-h-40 flex-1 overflow-y-auto divide-y">
          {isPending && <p role="status" className="p-5 text-sm text-muted-foreground">{t("loading")}</p>}
          {error && <p role="alert" className="p-5 text-sm text-destructive">{t("load_error")}</p>}
          {!isPending && !error && !conversations.length && <p className="p-5 text-sm text-muted-foreground">{t("empty")}</p>}
          {conversations.map((row) => {
            const active = selected?.id === row.id;
            return (
              <button type="button" key={row.id} aria-pressed={active} onClick={() => {
                if (row.id !== selected?.id) setMessagePage(1);
                setSelectedId(row.id);
                setShowDetails(true);
              }} className={`flex min-h-[4.4rem] w-full items-center gap-3 border-l-2 px-4 py-2.5 text-left focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-emerald-700 ${active
                ? "border-emerald-700 bg-emerald-50 dark:bg-emerald-950/60"
                : "border-transparent hover:bg-muted/70"}`}>
                <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground">
                  <UserRound className="size-4" aria-hidden="true" />
                </span>
                <span className="min-w-0 flex-1 space-y-0.5">
                  <span className="flex items-baseline justify-between gap-2">
                    <span className="truncate text-sm font-semibold">{displayName(row)} <span className="font-normal text-muted-foreground">#{row.id}</span></span>
                    <time className="shrink-0 text-xs text-muted-foreground">{shortDate.format(dateOf(row))}</time>
                  </span>
                  <span className="block truncate text-xs text-muted-foreground">
                    {row.support_notified_at && <span className="font-medium text-emerald-700 dark:text-emerald-300">{t("support")} · </span>}
                    {row.latest_message?.content || t("empty_messages")}
                  </span>
                </span>
              </button>
            );
          })}
        </div>
        <Pager page={page} last={pagination.last_page ?? 1} onPage={changePage} />
      </section>

      <section aria-label={t("transcript")} className={`${showDetails ? "flex" : "hidden lg:flex"} min-w-0 flex-col bg-muted/45`}>
        {selected ? (
          <>
            <header className="flex flex-wrap items-start justify-between gap-3 border-b bg-card p-4 md:p-5">
              <div className="flex min-w-0 items-start gap-2">
                <Button type="button" variant="ghost" size="icon" aria-label={t("back")} onClick={() => setShowDetails(false)} className="-ml-2 shrink-0 lg:hidden">
                  <ArrowLeft className="size-4" />
                </Button>
                <div className="min-w-0">
                  <h2 className="break-words text-lg font-semibold">{displayName(selected)}</h2>
                  <p className="mt-1 break-words text-xs text-muted-foreground">{t("number", { number: selected.id })} · {dateTime.format(dateOf(selected))} · {t("message_count", { count: selected.messages_count })}</p>
                  {selected.customer?.email && <p className="mt-1 break-all text-xs text-muted-foreground">{selected.customer.email}</p>}
                </div>
              </div>
              {whatsappState && (
                <span className="inline-flex items-center gap-1.5 rounded-md bg-emerald-100 px-2.5 py-1.5 text-xs font-medium text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">
                  <MessageCircle className="size-3.5" />{t("whatsapp_alert")} · {t(whatsappState)}
                </span>
              )}
            </header>
            <div className="min-h-44 max-h-[34rem] space-y-4 overflow-y-auto p-4 md:p-6">
              {messagesLoading && <p role="status" className="text-sm text-muted-foreground">{t("loading")}</p>}
              {messageError && <p role="alert" className="text-sm text-destructive">{t("load_error")}</p>}
              {!messagesLoading && !messageError && !messages.length && <p className="text-sm text-muted-foreground">{t("empty_messages")}</p>}
              {messages.map((message) => {
                const fromCustomer = message.role === "user";
                const label = fromCustomer ? displayName(selected) : message.role === "assistant" ? t("assistant") : t("system");
                return (
                  <article key={message.id} className={`flex flex-col ${fromCustomer ? "items-end" : "items-start"}`}>
                    <div className="mb-1 text-xs text-muted-foreground">
                      {label} · <time dateTime={message.created_at}>{messageTime.format(new Date(message.created_at))}</time>
                    </div>
                    <p className={`max-w-[94%] whitespace-pre-wrap break-words rounded-lg border px-3 py-2 text-sm leading-6 md:max-w-[82%] ${fromCustomer
                      ? "border-emerald-200 bg-emerald-50 dark:border-emerald-900 dark:bg-emerald-950/70"
                      : "bg-card"}`}>{message.content}</p>
                  </article>
                );
              })}
            </div>
            {(messagePagination.last_page ?? 1) > 1 && <Pager page={messagePage} last={messagePagination.last_page} onPage={setMessagePage} />}
          </>
        ) : <p className="m-auto p-6 text-sm text-muted-foreground">{t("select")}</p>}
      </section>
    </div>
  );
}

function Pager({ page, last, onPage }: { page: number; last: number; onPage: (page: number) => void }) {
  const t = useTranslations("chat_center");
  return (
    <div className="flex items-center justify-between gap-2 border-t bg-card px-3 py-2.5">
      <Button type="button" variant="ghost" size="sm" disabled={page <= 1} onClick={() => onPage(page - 1)}>
        <ChevronLeft className="mr-1 size-4" />{t("previous")}
      </Button>
      <span className="text-xs tabular-nums text-muted-foreground">{page} / {last}</span>
      <Button type="button" variant="ghost" size="sm" disabled={page >= last} onClick={() => onPage(page + 1)}>
        {t("next")}<ChevronRight className="ml-1 size-4" />
      </Button>
    </div>
  );
}
