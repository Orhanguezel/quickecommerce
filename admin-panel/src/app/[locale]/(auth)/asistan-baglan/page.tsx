"use client";

import { useEffect, useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { ShieldCheck } from "lucide-react";
import Cookies from "js-cookie";
import SignInForm from "@/components/molecules/forms/sign-in";
import { Button } from "@/components/ui/button";
import { AUTH_TOKEN_KEY, AUTH_USER } from "@/lib/constants";
import { useBaseService } from "@/modules/core/base.service";

const apiPath = "/v1/admin/assistant-mcp";

type Scope = { code: string; title: string; description: string; mode: "read" | "write" };
type Consent = {
  provider: string; scopes: Scope[]; stores: { id: number; name: string }[]; durations: number[];
  preferred_scopes?: string[]; preferred_store_id?: number | null;
};

function ConsentForm({ data, flow }: { data: Consent; flow: string }) {
  const api = useBaseService(apiPath).getAxiosInstance();
  const [selected, setSelected] = useState(() => data.scopes
    .filter(scope => scope.mode !== "write" && (!data.preferred_scopes || data.preferred_scopes.includes(scope.code)))
    .map(scope => scope.code));
  const [days, setDays] = useState(90);
  const [storeId, setStoreId] = useState(data.preferred_store_id?.toString() ?? "");
  const [notice, setNotice] = useState("");
  const [busy, setBusy] = useState(false);
  const readScopes = data.scopes.filter(scope => scope.mode !== "write");
  const writeScopes = data.scopes.filter(scope => scope.mode === "write");

  async function decide(allow: boolean) {
    setBusy(true);
    setNotice("");
    try {
      const response = await api.post<{ redirect_uri: string }>(
        apiPath + "/requests/" + flow,
        { allow, scopes: selected, days, store_id: storeId ? Number(storeId) : null },
        { withCredentials: true },
      );
      window.location.assign(response.data.redirect_uri);
    } catch {
      setNotice("Bağlantı tamamlanamadı. Oturumunuzu kontrol edip asistan üzerinden yeniden deneyin.");
      setBusy(false);
    }
  }

  return (
    <>
      <p className="text-sm text-muted-foreground"><strong className="text-foreground">{data.provider}</strong> Sportoonline hesabınıza erişmek istiyor. Erişim, seçtiğiniz kapsamlarla ve panel yetkinizle sınırlıdır.</p>
      {data.preferred_scopes && <p className="rounded-md bg-muted p-3 text-sm">Panelde kaydettiğiniz okuma kapsamları seçili. Erişim vermeden önce seçimlerinizi kontrol edin.</p>}
      {data.stores.length > 0 && (
        <label className="grid gap-1.5 text-sm font-medium">
          Mağaza
          <select className="rounded-md border bg-background px-3 py-2" value={storeId} onChange={event => setStoreId(event.target.value)}>
            <option value="">Tüm mağazalar</option>
            {data.stores.map(store => <option key={store.id} value={store.id}>{store.name}</option>)}
          </select>
        </label>
      )}
      {[
        { title: "Okuma kapsamları", scopes: readScopes },
        { title: "Yazma kapsamları", scopes: writeScopes },
      ].filter(group => group.scopes.length > 0).map(group => (
        <fieldset key={group.title} className="grid gap-2">
          <legend className="mb-2 text-sm font-medium">{group.title}</legend>
          {group.scopes.map(scope => (
            <label key={scope.code} className="flex items-start gap-3 rounded-md border p-3">
              <input
                type="checkbox" className="mt-1 accent-primary" checked={selected.includes(scope.code)}
                onChange={event => setSelected(current => event.target.checked ? [...current, scope.code] : current.filter(code => code !== scope.code))}
              />
              <span className="text-sm"><strong className="block">{scope.title}</strong><span className="text-muted-foreground">{scope.description}</span></span>
            </label>
          ))}
        </fieldset>
      ))}
      {data.scopes.length === 0 && <p className="text-sm">Bu hesapta kullanılabilir asistan yetkisi bulunmuyor.</p>}
      <label className="grid gap-1.5 text-sm font-medium">
        Bağlantı süresi
        <select className="rounded-md border bg-background px-3 py-2" value={days} onChange={event => setDays(Number(event.target.value))}>
          {data.durations.map(day => <option key={day} value={day}>{day} gün</option>)}
        </select>
      </label>
      {notice && <p role="alert" className="text-sm text-destructive">{notice}</p>}
      <div className="flex flex-wrap gap-2">
        <Button type="button" disabled={busy || selected.length === 0} onClick={() => void decide(true)}>Onayla ve bağlan</Button>
        <Button type="button" variant="outline" disabled={busy} onClick={() => void decide(false)}>Reddet</Button>
      </div>
    </>
  );
}

export default function AssistantConsentPage() {
  const api = useBaseService(apiPath).getAxiosInstance();
  const [flow, setFlow] = useState<string>();
  const [signedIn, setSignedIn] = useState(false);

  useEffect(() => {
    const request = new URLSearchParams(window.location.search).get("istek") ?? "";
    setFlow(/^[A-Za-z0-9_-]{43}$/.test(request) ? request : "");
    setSignedIn(Boolean(Cookies.get(AUTH_TOKEN_KEY)) && Cookies.get(AUTH_USER) === "system_level");
  }, []);

  const consent = useQuery({
    queryKey: ["assistant-consent", flow],
    enabled: Boolean(flow) && signedIn,
    queryFn: async () => (await api.get<Consent>(apiPath + "/requests/" + flow, { withCredentials: true })).data,
    retry: false,
  });

  if (flow && !signedIn) {
    return (
      <main className="mx-auto max-w-5xl">
        <h1 className="px-6 pt-6 text-lg font-semibold">Asistan bağlantısını onaylamak için giriş yapın</h1>
        <SignInForm isRedirect={false} onSignedIn={() => setSignedIn(true)} />
      </main>
    );
  }

  return (
    <main className="mx-auto max-w-xl p-4 sm:p-8">
      <section className="grid gap-5 rounded-xl border bg-card p-5 shadow-sm sm:p-7">
        <h1 className="flex items-center gap-2 text-xl font-semibold"><ShieldCheck aria-hidden className="size-5" />Asistan bağlantı onayı</h1>
        {flow === "" && <p role="alert" className="text-sm">Geçerli bir bağlantı isteği bulunamadı. ChatGPT veya Claude içinden bağlantıyı başlatın.</p>}
        {flow !== "" && consent.isPending && <p role="status" className="text-sm">Bağlantı isteği doğrulanıyor…</p>}
        {consent.isError && <p role="alert" className="text-sm">Bağlantı isteği açılamadı. ChatGPT veya Claude içinden bu tarayıcıda tekrar başlatın.</p>}
        {consent.data && flow && <ConsentForm data={consent.data} flow={flow} />}
      </section>
    </main>
  );
}
