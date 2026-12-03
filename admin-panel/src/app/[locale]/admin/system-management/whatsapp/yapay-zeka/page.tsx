"use client";

import { ArrowUpRight, BookOpen, Settings2, Sparkles } from "lucide-react";
import { isAxiosError } from "axios";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { useAiChatSettingsQuery } from "@/modules/admin-section/chat/chat.action";
import type { AiChatSettings } from "@/modules/admin-section/chat/chat.type";
import { Link } from "@/routing";
import { useWhatsappInboxStatus } from "../whatsapp-data";

const providerLabels = { openai: "OpenAI", groq: "Groq", anthropic: "Anthropic", gemini: "Gemini" };

export default function WhatsappAiPage() {
  const inbox = useWhatsappInboxStatus();
  const { AiChatSettingsData, error, isPending, refetch } = useAiChatSettingsQuery();
  const settings = AiChatSettingsData as AiChatSettings & { whatsapp_support?: { phone?: string | null } };
  const provider = settings.com_ai_chat_active_provider || "groq";
  const prompt = settings.translations?.tr || settings.com_ai_chat_system_prompt;
  const supportPhone = settings.whatsapp_support?.phone;
  const active = inbox.data?.ai_replies_enabled && inbox.data.ready;
  const statusLabel = inbox.isPending ? "Kontrol ediliyor"
    : inbox.isError ? "Durum alınamadı"
    : !inbox.data?.configured ? "Hesap bağlı değil"
    : !inbox.data.ai_replies_enabled ? "Kapalı"
    : !inbox.data.ready ? "Bağlantı kontrolü gerekli" : "Açık";
  const forbidden = isAxiosError(error) && error.response?.status === 403;

  return (
    <div className="space-y-4">
      <Card>
        <CardHeader>
          <div className="flex flex-wrap items-center justify-between gap-3">
            <CardTitle className="flex items-center gap-2 text-lg">
              <Sparkles aria-hidden className="size-5 text-primary" />
              WhatsApp yapay zekâ yanıtları
            </CardTitle>
            <Badge variant={active ? "default" : "secondary"}>{statusLabel}</Badge>
          </div>
          <p className="text-sm text-muted-foreground">
            Asistan, yeni yazılı müşteri mesajlarını Sohbet Merkezi’ndeki yanıt talimatları ve bilgi bankasıyla yanıtlar. Temsilci devreye girdiğinde otomatik yanıt durur.
          </p>
        </CardHeader>
        {inbox.isError && (
          <CardContent>
            <Button type="button" variant="outline" size="sm" onClick={() => inbox.refetch()}>Durumu yeniden kontrol et</Button>
          </CardContent>
        )}
      </Card>

      <Card>
        <CardHeader>
          <CardTitle className="text-base">Ortak asistan ayarları</CardTitle>
        </CardHeader>
        <CardContent className="space-y-4">
          {isPending ? (
            <p role="status" className="text-sm text-muted-foreground">Ayarlar yükleniyor…</p>
          ) : error ? (
            <div className="space-y-2" role="alert">
              <p className="text-sm text-muted-foreground">
                {forbidden ? "Ayarları görmek için Sohbet Ayarları yetkisi gerekiyor." : "Asistan ayarları yüklenemedi."}
              </p>
              {!forbidden && <Button type="button" variant="outline" size="sm" onClick={() => refetch()}>Tekrar dene</Button>}
            </div>
          ) : (
            <>
              <dl className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {[
                  ["Sağlayıcı", providerLabels[provider]],
                  ["Model", settings.com_ai_chat_model || "Varsayılan model"],
                  ["Yanıt token sınırı", Number(settings.com_ai_chat_max_tokens || 1024).toLocaleString("tr-TR")],
                  ["Yanıt çeşitliliği", Number(settings.com_ai_chat_temperature || 0.7).toLocaleString("tr-TR")],
                  ["İnsan desteği hattı", supportPhone || "Tanımlı değil"],
                ].map(([label, value]) => (
                  <div key={label} className="min-w-0 rounded-lg border bg-muted/40 p-3">
                    <dt className="text-xs text-muted-foreground">{label}</dt>
                    <dd className="mt-1 break-words text-sm font-medium">{value}</dd>
                  </div>
                ))}
              </dl>
              {prompt && (
                <details className="rounded-lg border p-3 text-sm">
                  <summary className="cursor-pointer font-medium">Türkçe yanıt talimatları</summary>
                  <p className="mt-3 whitespace-pre-wrap break-words text-muted-foreground">{prompt}</p>
                </details>
              )}
              <div className="flex flex-wrap gap-2">
                <Button variant="outline" size="sm" asChild>
                  <Link href="/admin/chat/settings#ai-settings">
                    <Settings2 aria-hidden className="size-4" /> Asistan ayarlarını düzenle <ArrowUpRight aria-hidden className="size-3.5" />
                  </Link>
                </Button>
                <Button variant="outline" size="sm" asChild>
                  <Link href="/admin/chat/settings#knowledge">
                    <BookOpen aria-hidden className="size-4" /> Bilgi bankasını düzenle <ArrowUpRight aria-hidden className="size-3.5" />
                  </Link>
                </Button>
              </div>
            </>
          )}
        </CardContent>
      </Card>
    </div>
  );
}
