"use client";

import { useState } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { isAxiosError } from "axios";
import { BookOpen, Copy, Link2, ShieldCheck } from "lucide-react";
import { Button } from "@/components/ui/button";
import { useBaseService } from "@/modules/core/base.service";
import { Link } from "@/routing";
import { PermissionMatrix, type PermissionArea } from "./permission-matrix";

const endpoint = "/v1/admin/assistant-mcp/connections";
const key = ["assistant-connections"];
const date = new Intl.DateTimeFormat("tr-TR", { dateStyle: "medium", timeStyle: "short", timeZone: "Europe/Istanbul" });

type Scope = { code: string; title: string; description: string; mode: "read" | "write" };
type Connection = {
  id: string; provider: string; owner: string; owner_id: number; store: string; scopes: Scope[];
  created_at: number; expires_at: number; revoked_at: number | null; last_used_at: number | null; requests: number;
  scope_confirmation_required: boolean;
};
type Management = { resource: string; scopes: Scope[]; can_manage_all: boolean; connections: Connection[]; permission_matrix: PermissionArea[] };
type Check = { active: boolean; scopes: Scope[]; tools: string[] };
type ScopeOption = Scope & { available: boolean; approved: boolean; active: boolean; selected: boolean };
type ScopeOptions = { revision: string; scopes: ScopeOption[]; requires_confirmation: boolean };

const format = (timestamp: number) => date.format(timestamp * 1000);

function ScopeEditor({ connection, areas, onSaved }: { connection: Connection; areas: PermissionArea[]; onSaved: () => void }) {
  const api = useBaseService(endpoint).getAxiosInstance();
  const path = `${endpoint}/${connection.id}/scopes`;
  const query = useQuery({
    queryKey: ["assistant-connection-scopes", connection.id],
    queryFn: async () => (await api.get<ScopeOptions>(path)).data,
    refetchOnWindowFocus: false,
    retry: false,
  });

  return (
    <div className="grid gap-3 rounded-lg bg-muted/40 p-3 sm:p-4">
      {query.isPending && <p role="status" className="text-sm">Kapsamlar yükleniyor…</p>}
      {query.isError && <p role="alert" className="text-sm text-destructive">Kapsamlar yüklenemedi.</p>}
      {query.data && <ScopeForm key={query.data.revision} data={query.data} path={path} connection={connection} areas={areas} onSaved={onSaved} />}
    </div>
  );
}

function ScopeForm({ data, path, connection, areas, onSaved }: {
  data: ScopeOptions; path: string; connection: Connection; areas: PermissionArea[]; onSaved: () => void;
}) {
  const api = useBaseService(endpoint).getAxiosInstance();
  const cache = useQueryClient();
  const [selected, setSelected] = useState(data.scopes.filter(scope => scope.selected).map(scope => scope.code));
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [stale, setStale] = useState(false);
  const changed = data.scopes.some(scope => scope.selected !== selected.includes(scope.code));
  const needsApproval = data.scopes.some(scope => !scope.approved && selected.includes(scope.code));
  const scopes = new Map(data.scopes.map(scope => [scope.code, { ...scope, selected: selected.includes(scope.code) }]));

  async function save() {
    if (!changed || busy || stale) return;
    setBusy(true);
    setError("");
    try {
      const { data: updated } = await api.patch<ScopeOptions>(path, { revision: data.revision, scopes: selected });
      cache.setQueryData(["assistant-connection-scopes", connection.id], updated);
      onSaved();
      void cache.invalidateQueries({ queryKey: key });
    } catch (error) {
      const conflicted = isAxiosError(error) && error.response?.status === 409;
      setStale(conflicted);
      setError(conflicted ? "Bağlantı bilgisi değişti. Güncel kapsamları açın ve seçiminizi tekrar yapın." : "Kapsamlar kaydedilemedi. Oturumunuzu ve panel yetkinizi kontrol edin.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <form className="grid gap-3" onSubmit={event => { event.preventDefault(); void save(); }}>
      <fieldset disabled={busy || stale} className="grid gap-3">
        <legend className="mb-1 text-sm font-semibold">Bağlantının yetki matrisi</legend>
        <div className="flex flex-wrap gap-2">
          <Button type="button" size="sm" variant="outline" onClick={() => {
            setSelected(data.scopes.filter(scope => scope.available && (scope.mode !== "write" || selected.includes(scope.code))).map(scope => scope.code));
          }}>Tüm okumaları seç</Button>
          <Button type="button" size="sm" variant="ghost" onClick={() => setSelected([])}>Seçimi temizle</Button>
        </div>
        <PermissionMatrix areas={areas} scopes={scopes} onToggle={(code, checked) => {
          setSelected(current => checked ? [...current, code] : current.filter(value => value !== code));
        }} />
      </fieldset>
      <p className="text-sm text-muted-foreground">Kaldırdığınız kapsamların erişimi kaydettiğinizde kapanır.</p>
      {needsApproval && <p className="rounded-md border bg-card px-3 py-2 text-sm">
        {data.requires_confirmation ? "Yeni kapsamlar onay bekliyor." : "Yeni kapsamlar için onay gerekir."} Bağlantı sahibi {connection.provider} üzerinden yeniden bağlanıp erişimi onaylayabilir.
      </p>}
      {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
      <div className="flex flex-wrap gap-2">
        <Button type="submit" size="sm" disabled={!changed || busy || stale}>{busy ? "Kaydediliyor…" : "Kapsamları kaydet"}</Button>
        {stale && <Button type="button" size="sm" variant="outline" onClick={() => {
          setStale(false);
          setError("");
          void cache.invalidateQueries({ queryKey: ["assistant-connection-scopes", connection.id] });
        }}>Güncel kapsamları aç</Button>}
      </div>
    </form>
  );
}

function ConnectionCard({ connection, areas }: { connection: Connection; areas: PermissionArea[] }) {
  const api = useBaseService(endpoint).getAxiosInstance();
  const cache = useQueryClient();
  const [busy, setBusy] = useState(false);
  const [confirm, setConfirm] = useState(false);
  const [notice, setNotice] = useState("");
  const [editing, setEditing] = useState(false);
  const [saved, setSaved] = useState(false);
  const [check, setCheck] = useState<Check>();
  const active = !connection.revoked_at && connection.expires_at * 1000 > Date.now();

  async function test() {
    setBusy(true);
    setNotice("");
    try {
      const response = await api.get<Check>(endpoint + "/" + connection.id + "/test");
      setCheck(response.data);
    } catch {
      setNotice("Bağlantı testi tamamlanamadı.");
    } finally {
      setBusy(false);
    }
  }

  async function revoke() {
    setBusy(true);
    setNotice("");
    try {
      await api.delete(endpoint + "/" + connection.id);
      setConfirm(false);
      setCheck(undefined);
      await cache.invalidateQueries({ queryKey: key });
    } catch {
      setNotice("Bağlantı kaldırılamadı.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <article className="grid gap-4 rounded-lg border p-4">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div><h3 className="font-semibold">{connection.provider} bağlantısı</h3><p className="text-sm text-muted-foreground">{connection.owner} · {connection.store}</p></div>
        <span className={active ? "rounded-full bg-primary/10 px-2.5 py-1 text-xs font-medium text-primary" : "rounded-full bg-muted px-2.5 py-1 text-xs"}>{connection.revoked_at ? "Kaldırıldı" : active ? "Etkin" : "Süresi doldu"}</span>
      </div>
      <dl className="grid gap-3 text-sm sm:grid-cols-4">
        <div><dt className="text-muted-foreground">Son kullanım</dt><dd>{connection.last_used_at ? format(connection.last_used_at) : "Henüz kullanılmadı"}</dd></div>
        <div><dt className="text-muted-foreground">İstek sayısı</dt><dd>{connection.requests.toLocaleString("tr-TR")}</dd></div>
        <div><dt className="text-muted-foreground">Oluşturuldu</dt><dd>{format(connection.created_at)}</dd></div>
        <div><dt className="text-muted-foreground">Bitiş</dt><dd>{format(connection.expires_at)}</dd></div>
      </dl>
      <div className="flex flex-wrap gap-2">
        {connection.scopes.map(scope => <span className="rounded-md border px-2 py-1 text-xs" key={scope.code}>{scope.title}</span>)}
        {connection.scopes.length === 0 && <span className="text-sm text-muted-foreground">Etkin kapsam yok</span>}
        {active && connection.scope_confirmation_required && <span className="rounded-md border bg-muted px-2 py-1 text-xs">Yeni kapsamlar onay bekliyor</span>}
      </div>
      <div className="flex flex-wrap gap-2">
        {active && <Button type="button" size="sm" variant="outline" aria-expanded={editing} onClick={() => { setEditing(!editing); setSaved(false); }}>
          {editing ? "Yetki matrisini kapat" : "Yetki matrisini aç"}
        </Button>}
        <Button type="button" size="sm" variant="outline" disabled={busy} onClick={() => void test()}>Bağlantıyı test et</Button>
        {active && <Button type="button" size="sm" variant="outline" disabled={busy} onClick={() => setConfirm(true)}>Kaldır</Button>}
      </div>
      {active && editing && <ScopeEditor connection={connection} areas={areas} onSaved={() => { setSaved(true); setCheck(undefined); }} />}
      {active && saved && <p role="status" className="text-sm text-primary">Kapsamlar kaydedildi.</p>}
      {confirm && <div className="flex flex-wrap items-center gap-2 rounded-md border p-3 text-sm">
        <span>Bu asistan bağlantısının erişimini iptal et.</span>
        <Button type="button" size="sm" variant="destructive" disabled={busy} onClick={() => void revoke()}>Erişimi iptal et</Button>
        <Button type="button" size="sm" variant="ghost" onClick={() => setConfirm(false)}>Vazgeç</Button>
      </div>}
      {notice && <p role="alert" className="text-sm text-destructive">{notice}</p>}
      {check && <div role="status" className="rounded-md bg-muted p-3 text-sm">
        {check.active ? "Bağlantı etkin. Kullanılabilir araçlar" : "Bu bağlantının etkin erişimi yok."}
        {check.active && <ul className="mt-1 list-inside list-disc">{check.tools.map(tool => <li key={tool}><code>{tool}</code></li>)}</ul>}
      </div>}
    </article>
  );
}

export default function AssistantConnectionsPage() {
  const api = useBaseService(endpoint).getAxiosInstance();
  const [showClosed, setShowClosed] = useState(false);
  const [ownerId, setOwnerId] = useState("");
  const [copied, setCopied] = useState(false);
  const query = useQuery({
    queryKey: key,
    queryFn: async () => (await api.get<Management>(endpoint)).data,
    retry: false,
  });
  const data = query.data;
  const rows = data?.connections ?? [];
  const areas = data?.permission_matrix ?? [];
  const allowed = new Map(data?.scopes.map(scope => [scope.code, { available: true, active: false, approved: true, selected: false }]));
  const writeAvailable = areas.some(area => area.write_enabled);
  const owners = Array.from(new Map(rows.map(row => [row.owner_id, row.owner])).entries());
  const visible = rows.filter(row => (showClosed || (!row.revoked_at && row.expires_at * 1000 > Date.now()))
    && (!ownerId || row.owner_id === Number(ownerId)));

  return (
    <main className="mx-auto grid max-w-6xl gap-5">
      <section className="grid gap-4 rounded-xl border bg-card p-5 sm:p-6">
        <h1 className="flex items-center gap-2 text-xl font-semibold"><Link2 aria-hidden className="size-5" />Asistan bağlantıları</h1>
        <p className="text-sm text-muted-foreground">ChatGPT ve Claude bağlantılarının erişimini, son kullanımını ve bitiş tarihini yönetebilirsiniz.</p>
        <div className="flex flex-wrap gap-2">
          <Button asChild variant="outline"><Link href="/admin/system-management/asistan/dokumantasyon"><BookOpen aria-hidden className="size-4" />Kurulum rehberi</Link></Button>
        </div>
        {data && (
          <div className="grid gap-2 rounded-lg bg-muted p-4">
            <p className="text-sm font-medium">Sunucu adresi</p>
            <div className="flex flex-wrap items-center gap-3">
              <code className="break-all text-sm">{data.resource}</code>
              <Button type="button" size="sm" variant="outline" onClick={() => void navigator.clipboard.writeText(data.resource).then(() => setCopied(true)).catch(() => setCopied(false))}>
                <Copy aria-hidden className="size-4" />{copied ? "Kopyalandı" : "Adresi kopyala"}
              </Button>
            </div>
          </div>
        )}
      </section>
      {query.isPending && <p role="status">Bağlantılar yükleniyor…</p>}
      {query.isError && <p role="alert" className="rounded-lg border bg-card p-4">Bağlantılar yüklenemedi. Panel oturumunuzu ve yetkinizi kontrol edin.</p>}
      {areas.length > 0 && <details className="rounded-xl border bg-card p-5 sm:p-6">
        <summary className="cursor-pointer rounded-sm font-semibold">Yetki matrisi</summary>
        <p className="mt-2 text-sm text-muted-foreground">
          Hesabınızın {allowed.size} MCP kapsamına erişimi var. {writeAvailable ? "Etkin erişimi bağlantı kartından kontrol edebilirsiniz." : "MCP yazma erişimi kapalı."}
        </p>
        <div className="mt-4"><PermissionMatrix areas={areas} scopes={allowed} /></div>
      </details>}
      {data && <section className="grid gap-4 rounded-xl border bg-card p-5 sm:p-6">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <h2 className="flex items-center gap-2 font-semibold"><ShieldCheck aria-hidden className="size-4" />{data.can_manage_all ? "İşletmedeki bağlantılar" : "Kendi bağlantılarım"}</h2>
          <div className="flex flex-wrap items-center gap-3 text-sm">
            {data.can_manage_all && owners.length > 0 &&
              <select aria-label="Kullanıcı" className="rounded-md border bg-background p-2" value={ownerId} onChange={event => setOwnerId(event.target.value)}>
                <option value="">Tüm kullanıcılar</option>
                {owners.map(([id, name]) => <option value={id} key={id}>{name}</option>)}
              </select>}
            <label className="flex items-center gap-2"><input type="checkbox" checked={showClosed} onChange={event => setShowClosed(event.target.checked)} />Kapananları göster</label>
          </div>
        </div>
        {visible.length > 0 ? visible.map(connection => <ConnectionCard key={connection.id} connection={connection} areas={areas} />) :
          <p className="rounded-lg border border-dashed p-5 text-sm text-muted-foreground">{rows.length ? "Bu filtreye uygun bağlantı bulunamadı." : "Henüz bağlantı yok. İlk bağlantıyı ChatGPT veya Claude üzerinden açabilirsiniz."}</p>}
      </section>}
    </main>
  );
}
