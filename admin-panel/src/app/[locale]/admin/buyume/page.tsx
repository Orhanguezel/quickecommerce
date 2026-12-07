"use client";

import { Suspense, useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { BookOpen, CalendarDays, CheckSquare, MessageSquare, Plus, Search } from "lucide-react";
import { useSearchParams } from "next/navigation";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { useBaseService } from "@/modules/core/base.service";
import { JournalDialog } from "./journal-dialog";
import {
  authorName, formatDate, journalEndpoint, journalKey, owners, statuses, storyKinds,
  type Editor, type List, type Permissions, type Story, type Task,
} from "./journal-types";

type Tab = "gorevler" | "hikaye";

function TaskCard({ task, permissions, onEdit }: { task: Task; permissions: Permissions; onEdit: (editor: Editor) => void }) {
  const isOpen = task.status === "acik";
  const overdue = isOpen && task.dueDate && task.dueDate < permissions.today;
  const closedBy = [task.closedFirstName, task.closedLastName].filter(Boolean).join(" ");
  return (
    <article className="grid gap-3 rounded-lg border bg-card p-4 sm:p-5">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <h3 className="min-w-0 break-words font-semibold">{task.title}</h3>
        <Badge variant={task.status === "yapildi" ? "default" : "outline"}>{statuses[task.status]}</Badge>
      </div>
      <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
        <span>#{task.id}</span>
        <span>{owners[task.owner]}</span>
        {task.dueDate && <span className="inline-flex items-center gap-1"><CalendarDays className="size-3.5" aria-hidden />{formatDate(task.dueDate)}</span>}
        {overdue && <span className="font-medium text-destructive">Termini geçti</span>}
        {authorName(task) && <span>Açan {authorName(task)}</span>}
        {task.doneDate && <span>Kapanış {formatDate(task.doneDate)}{closedBy && " · " + closedBy}</span>}
      </div>
      {task.detail && <p className="whitespace-pre-wrap break-words text-sm">{task.detail}</p>}
      {task.doneNote && <div className="grid gap-1 rounded-md bg-muted p-3 text-sm">
        <strong className="text-xs">Sonuç notu</strong>
        <p className="whitespace-pre-wrap break-words">{task.doneNote}</p>
      </div>}
      {(permissions.update || permissions.delete) && <div className="flex flex-wrap gap-2">
        {permissions.update && <>
          {isOpen
            ? <>
                <Button type="button" size="sm" onClick={() => onEdit({ type: "status", task, status: "yapildi" })}>Tamamla</Button>
                <Button type="button" size="sm" variant="outline" onClick={() => onEdit({ type: "status", task, status: "iptal" })}>İptal et</Button>
              </>
            : <Button type="button" size="sm" variant="outline" onClick={() => onEdit({ type: "status", task, status: "acik" })}>Yeniden aç</Button>}
          <Button type="button" size="sm" variant="ghost" onClick={() => onEdit({ type: "task", task })}>Düzenle</Button>
        </>}
        {permissions.delete && <Button type="button" size="sm" variant="ghost" onClick={() => onEdit({ type: "delete", kind: "gorevler", record: task })}>Sil</Button>}
      </div>}
    </article>
  );
}

function StoryCard({ story, permissions, onEdit }: { story: Story; permissions: Permissions; onEdit: (editor: Editor) => void }) {
  return (
    <article className="grid gap-3 rounded-lg border bg-card p-4 sm:p-5">
      <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
        <Badge variant="outline">{storyKinds[story.kind]}</Badge>
        <time dateTime={story.entryDate}>{formatDate(story.entryDate)}</time>
        {authorName(story) && <span>{authorName(story)}</span>}
        {story.taskId !== null && <span>Görev #{story.taskId}</span>}
      </div>
      <h3 className="break-words font-semibold">{story.title}</h3>
      {story.body && <p className="whitespace-pre-wrap break-words text-sm">{story.body}</p>}
      <div className="flex flex-wrap gap-2">
        <Button type="button" size="sm" variant="outline" onClick={() => onEdit({ type: "comments", story })}>
          <MessageSquare className="size-4" aria-hidden /> Yorumlar ({story.commentCount})
        </Button>
        {story.taskId === null && story.kind !== "yazilimci_notu" && permissions.update &&
          <Button type="button" size="sm" variant="ghost" onClick={() => onEdit({ type: "story", story })}>Düzenle</Button>}
        {story.taskId === null && permissions.delete &&
          <Button type="button" size="sm" variant="ghost" onClick={() => onEdit({ type: "delete", kind: "hikayeler", record: story })}>Sil</Button>}
      </div>
    </article>
  );
}

function JournalTab({ tab, permissions, onEdit }: { tab: Tab; permissions: Permissions; onEdit: (editor: Editor) => void }) {
  const isTaskTab = tab === "gorevler";
  const api = useBaseService(journalEndpoint).getAxiosInstance();
  const [query, setQuery] = useState("");
  const [filter, setFilter] = useState("");
  const [closed, setClosed] = useState(false);
  const [page, setPage] = useState(1);
  const taskList = useQuery({
    queryKey: [...journalKey, "gorevler", query, filter, closed, page],
    queryFn: async () => (await api.get<List<Task>>(journalEndpoint + "/gorevler", {
      params: { q: query.trim(), owner: filter, kapali: closed ? 1 : 0, page },
    })).data,
    enabled: isTaskTab,
    retry: false,
  });
  const storyList = useQuery({
    queryKey: [...journalKey, "hikayeler", query, filter, page],
    queryFn: async () => (await api.get<List<Story>>(journalEndpoint + "/hikayeler", {
      params: { q: query.trim(), kind: filter, page },
    })).data,
    enabled: !isTaskTab,
    retry: false,
  });
  const active = isTaskTab ? taskList : storyList;
  const total = active.data?.total ?? 0;
  const lastPage = active.data?.lastPage ?? 1;
  return (
    <div className="grid gap-4">
      <div className="flex flex-wrap items-end gap-3">
        <label className="relative min-w-[12rem] flex-1">
          <span className="sr-only">{isTaskTab ? "Görev ara" : "Hikâye ara"}</span>
          <Search className="pointer-events-none absolute left-3 top-3 size-4 text-muted-foreground" aria-hidden />
          <Input className="pl-9" placeholder={isTaskTab ? "Görev ara" : "Hikâye ara"} value={query} maxLength={100}
            onChange={event => { setQuery(event.target.value); setPage(1); }} />
        </label>
        <select aria-label={isTaskTab ? "Sorumlu" : "Hikâye türü"} className="h-10 max-w-full rounded-md border border-input bg-background px-3 text-sm"
          value={filter} onChange={event => { setFilter(event.target.value); setPage(1); }}>
          <option value="">{isTaskTab ? "Tüm sorumlular" : "Tüm türler"}</option>
          {Object.entries(isTaskTab ? owners : storyKinds).map(([key, label]) => <option value={key} key={key}>{label}</option>)}
        </select>
        {isTaskTab && <select aria-label="Görev durumu" className="h-10 rounded-md border border-input bg-background px-3 text-sm"
          value={closed ? "1" : "0"} onChange={event => { setClosed(event.target.value === "1"); setPage(1); }}>
          <option value="0">Açık görevler</option>
          <option value="1">Kapananlar</option>
        </select>}
      </div>
      {active.isPending && <p className="text-sm text-muted-foreground" role="status">Kayıtlar yükleniyor…</p>}
      {active.isError && <p className="text-sm text-destructive" role="alert">Kayıtlar yüklenemedi.</p>}
      {active.data && <p className="text-xs text-muted-foreground" aria-live="polite">{total} {isTaskTab ? "görev" : "hikâye"}</p>}
      {active.data?.items.length === 0 && <p className="rounded-lg border border-dashed bg-card p-6 text-sm text-muted-foreground">
        {query || filter ? "Filtreye uygun kayıt bulunamadı." : isTaskTab ? "Bu durumda görev yok." : "Henüz hikâye yok."}
      </p>}
      {isTaskTab
        ? taskList.data?.items.map(task => <TaskCard key={task.id} task={task} permissions={permissions} onEdit={onEdit} />)
        : storyList.data?.items.map(story => <StoryCard key={story.id} story={story} permissions={permissions} onEdit={onEdit} />)}
      {(lastPage > 1 || page > 1) && <div className="flex items-center justify-between gap-2">
        <Button type="button" variant="outline" size="sm" disabled={page <= 1} onClick={() => setPage(page - 1)}>Önceki</Button>
        <span className="text-sm text-muted-foreground">{page} / {Math.max(page, lastPage)}</span>
        <Button type="button" variant="outline" size="sm" disabled={page >= lastPage} onClick={() => setPage(page + 1)}>Sonraki</Button>
      </div>}
    </div>
  );
}

function JournalWorkspace() {
  const params = useSearchParams();
  const tab: Tab = params.get("tab") === "hikaye" ? "hikaye" : "gorevler";
  const [editor, setEditor] = useState<Editor | null>(null);
  const api = useBaseService(journalEndpoint).getAxiosInstance();
  const query = useQuery({
    queryKey: [...journalKey, "yetkiler"],
    queryFn: async () => (await api.get<Permissions>(journalEndpoint + "/yetkiler")).data,
    retry: false,
  });
  const permissions = query.data;
  return (
    <div className="mx-auto grid max-w-5xl gap-5">
      <header className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-5 sm:p-6">
        <h1 className="flex items-center gap-2 text-xl font-semibold"><BookOpen className="size-5" aria-hidden /> Büyüme Günlüğü</h1>
        {permissions?.insert && <Button type="button" onClick={() => setEditor({ type: tab === "gorevler" ? "task" : "story" })}>
          <Plus className="size-4" aria-hidden /> {tab === "gorevler" ? "Yeni görev" : "Yeni hikâye"}
        </Button>}
      </header>
      {query.isPending && <p role="status" className="text-sm">Yetkiler yükleniyor…</p>}
      {query.isError && <p role="alert" className="rounded-lg border bg-card p-4 text-sm">Büyüme Günlüğü açılamadı. Panel oturumunuzu ve yetkinizi kontrol edin.</p>}
      {permissions?.view && <Tabs value={tab} onValueChange={value => {
        const next = new URLSearchParams(params.toString());
        next.set("tab", value);
        window.history.pushState(null, "", "?" + next.toString());
      }} className="grid gap-3">
        <TabsList aria-label="Büyüme Günlüğü bölümleri" className="w-fit gap-1">
          <TabsTrigger value="gorevler"><CheckSquare className="mr-1.5 size-4" aria-hidden /> Görevler</TabsTrigger>
          <TabsTrigger value="hikaye"><BookOpen className="mr-1.5 size-4" aria-hidden /> Hikâye</TabsTrigger>
        </TabsList>
        <TabsContent value={tab}>
          <JournalTab key={tab} tab={tab} permissions={permissions} onEdit={setEditor} />
        </TabsContent>
      </Tabs>}
      {editor && permissions && <JournalDialog editor={editor} permissions={permissions} onClose={() => setEditor(null)} />}
    </div>
  );
}

export default function GrowthJournalPage() {
  return <Suspense fallback={<p role="status">Büyüme Günlüğü yükleniyor…</p>}><JournalWorkspace /></Suspense>;
}
