"use client";

import { useState, type FormEvent } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { isAxiosError } from "axios";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Textarea } from "@/components/ui/textarea";
import { useBaseService } from "@/modules/core/base.service";
import {
  authorName, formatDate, journalEndpoint, journalKey, manualStoryKinds, owners, statuses,
  type Comment, type Editor, type List, type Permissions,
} from "./journal-types";

const selectClass = "h-10 w-full rounded-md border border-input bg-background px-3 text-sm";

function dialogTitle(editor: Editor) {
  switch (editor.type) {
    case "task": return editor.task ? "Görevi düzenle" : "Yeni görev";
    case "story": return editor.story ? "Hikâyeyi düzenle" : "Yeni hikâye";
    case "status":
      if (editor.status === "acik") return "Görevi yeniden aç";
      return editor.status === "yapildi" ? "Görevi tamamla" : "Görevi iptal et";
    case "delete": return "Kayıt silinsin mi?";
    case "comments": return "Hikâye yorumları";
  }
}

function mutationFields(editor: Editor, form: FormData) {
  switch (editor.type) {
    case "task":
      return { title: form.get("title"), detail: form.get("detail"), owner: form.get("owner"), dueDate: form.get("dueDate") || null };
    case "story":
      return { title: form.get("title"), body: form.get("body"), kind: form.get("kind"), entryDate: form.get("entryDate") };
    case "status": return { status: editor.status, note: form.get("note") };
    case "comments": return { body: form.get("body") };
    case "delete": return undefined;
  }
}

export function JournalDialog({ editor, permissions, onClose }: {
  editor: Editor; permissions: Permissions; onClose: () => void;
}) {
  const api = useBaseService(journalEndpoint).getAxiosInstance();
  const cache = useQueryClient();
  const [commentPage, setCommentPage] = useState(1);
  const [commentDraft, setCommentDraft] = useState("");
  const storyId = editor.type === "comments" ? editor.story.id : null;
  const comments = useQuery({
    queryKey: [...journalKey, "yorumlar", storyId, commentPage],
    queryFn: async () => (await api.get<List<Comment>>(`${journalEndpoint}/hikayeler/${storyId}/yorumlar`, { params: { page: commentPage } })).data,
    enabled: storyId !== null,
    retry: false,
  });
  const save = useMutation({
    mutationFn: async (form: FormData) => {
      const fields = mutationFields(editor, form);
      switch (editor.type) {
        case "task":
          return editor.task ? api.patch(`${journalEndpoint}/gorevler/${editor.task.id}`, fields) : api.post(journalEndpoint + "/gorevler", fields);
        case "story":
          return editor.story ? api.patch(`${journalEndpoint}/hikayeler/${editor.story.id}`, fields) : api.post(journalEndpoint + "/hikayeler", fields);
        case "status": return api.post(`${journalEndpoint}/gorevler/${editor.task.id}/durum`, fields);
        case "comments": return api.post(`${journalEndpoint}/hikayeler/${editor.story.id}/yorumlar`, fields);
        case "delete": return api.delete(`${journalEndpoint}/${editor.kind}/${editor.record.id}`);
      }
    },
    onSuccess: async () => {
      if (editor.type === "comments") {
        setCommentDraft("");
        setCommentPage(1);
      } else {
        onClose();
      }
      await cache.invalidateQueries({ queryKey: journalKey });
    },
  });
  const error = isAxiosError<{ message?: string }>(save.error) && save.error.response?.data?.message
    ? save.error.response.data.message : "Kayıt tamamlanamadı. Tekrar deneyin.";

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!save.isPending) save.mutate(new FormData(event.currentTarget));
  }

  const isEdit = editor.type === "task" || editor.type === "story";
  const title = dialogTitle(editor);
  const description = editor.type === "status" ? editor.task.title
    : editor.type === "comments" ? editor.story.title
    : editor.type === "delete" ? editor.record.title : null;

  return (
    <Dialog open onOpenChange={open => { if (!open && !save.isPending) onClose(); }}>
      <DialogContent className="max-h-[90dvh] w-[calc(100%-1.5rem)] overflow-y-auto rounded-lg">
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
          <DialogDescription className={description ? undefined : "sr-only"}>
            {description ?? title}
          </DialogDescription>
        </DialogHeader>
        <form className="grid gap-4" onSubmit={submit}>
          <fieldset disabled={save.isPending} className="grid gap-4">
            {isEdit && <label className="grid gap-1.5 text-sm font-medium">
              Başlık
              <Input name="title" defaultValue={editor.type === "task" ? editor.task?.title : editor.story?.title} required minLength={2} maxLength={240} />
            </label>}
            {editor.type === "task" && <>
              <div className="grid gap-3 sm:grid-cols-2">
                <label className="grid gap-1.5 text-sm font-medium">Sorumlu
                  <select name="owner" defaultValue={editor.task?.owner ?? "ekip"} className={selectClass}>
                    {Object.entries(owners).map(([key, label]) => <option value={key} key={key}>{label}</option>)}
                  </select>
                </label>
                <label className="grid gap-1.5 text-sm font-medium">Termin
                  <Input name="dueDate" type="date" defaultValue={editor.task ? editor.task.dueDate ?? "" : permissions.today} />
                </label>
              </div>
              <label className="grid gap-1.5 text-sm font-medium">Görev notu
                <Textarea name="detail" defaultValue={editor.task?.detail} rows={5} maxLength={5000} />
              </label>
            </>}
            {editor.type === "story" && <>
              <div className="grid gap-3 sm:grid-cols-2">
                <label className="grid gap-1.5 text-sm font-medium">Tür
                  <select name="kind" defaultValue={editor.story?.kind ?? "gozlem"} className={selectClass}>
                    {manualStoryKinds.map(([key, label]) => <option value={key} key={key}>{label}</option>)}
                  </select>
                </label>
                <label className="grid gap-1.5 text-sm font-medium">Tarih
                  <Input name="entryDate" type="date" defaultValue={editor.story?.entryDate ?? permissions.today} max={permissions.today} required />
                </label>
              </div>
              <label className="grid gap-1.5 text-sm font-medium">Hikâye
                <Textarea name="body" defaultValue={editor.story?.body} rows={5} maxLength={20000} />
              </label>
            </>}
            {editor.type === "status" && editor.status !== "acik" && <label className="grid gap-1.5 text-sm font-medium">
              {editor.status === "yapildi" ? "Sonuç notu" : "İptal notu"}
              <Textarea name="note" rows={4} maxLength={5000} />
              {editor.status === "yapildi" && <span className="text-xs font-normal text-muted-foreground">Sonuç Hikâye’ye eklenir.</span>}
            </label>}
            {editor.type === "comments" && <>
              {comments.isPending && <p role="status" className="text-sm">Yorumlar yükleniyor…</p>}
              {comments.isError && <p role="alert" className="text-sm text-destructive">Yorumlar yüklenemedi.</p>}
              {comments.data?.total === 0 && <p className="text-sm text-muted-foreground">Henüz yorum yok.</p>}
              {comments.data?.items.map(comment => <div key={comment.id} className="grid gap-1 rounded-md border p-3 text-sm">
                <p className="text-xs text-muted-foreground">{authorName(comment) || "Eski kullanıcı"} · {formatDate(comment.createdAt)}</p>
                <p className="whitespace-pre-wrap break-words">{comment.body}</p>
              </div>)}
              {!!comments.data && comments.data.lastPage > 1 && <div className="flex items-center gap-2 text-sm">
                <Button type="button" size="sm" variant="outline" disabled={commentPage <= 1} onClick={() => setCommentPage(commentPage - 1)}>Önceki</Button>
                <span>{commentPage} / {comments.data.lastPage}</span>
                <Button type="button" size="sm" variant="outline" disabled={commentPage >= comments.data.lastPage} onClick={() => setCommentPage(commentPage + 1)}>Sonraki</Button>
              </div>}
              {permissions.insert && <label className="grid gap-1.5 text-sm font-medium">Yorum
                <Textarea name="body" value={commentDraft} onChange={event => setCommentDraft(event.target.value)} rows={3} required maxLength={5000} />
              </label>}
            </>}
            {editor.type === "delete" && <p className="text-sm text-muted-foreground">Kayıt kalıcı olarak silinir.</p>}
          </fieldset>
          {save.isError && <p role="alert" className="text-sm text-destructive">{error}</p>}
          <div className="flex flex-wrap justify-end gap-2">
            <Button type="button" variant="outline" disabled={save.isPending} onClick={onClose}>Kapat</Button>
            {(editor.type !== "comments" || permissions.insert) && <Button type="submit" disabled={save.isPending}
              variant={editor.type === "delete" ? "destructive" : "default"}>
              {save.isPending ? "Kaydediliyor…" : editor.type === "delete" ? "Sil"
                : editor.type === "status" ? statuses[editor.status] : editor.type === "comments" ? "Yorum ekle" : "Kaydet"}
            </Button>}
          </div>
        </form>
      </DialogContent>
    </Dialog>
  );
}
