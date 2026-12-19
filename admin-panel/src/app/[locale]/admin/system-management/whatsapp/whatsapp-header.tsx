"use client";

import { MessageCircle } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import { cn } from "@/lib/utils";
import { Link } from "@/routing";
import WhatsappTabs from "./whatsapp-tabs";
import { useWhatsappInboxStatus } from "./whatsapp-data";
import styles from "./whatsapp.module.css";

export default function WhatsappHeader() {
  const { data } = useWhatsappInboxStatus();
  const connected = data?.connected;

  return (
    <header className={cn("overflow-hidden rounded-xl border text-card-foreground shadow-sm", styles.workspaceHeader)}>
      <div className={cn(styles.accountBar, "flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3 sm:px-5")}>
        <h1 className="flex items-center gap-2 text-xl font-semibold tracking-tight">
          <MessageCircle aria-hidden className="size-5" /> WhatsApp Business
        </h1>
        {data && (
          <div className="flex flex-wrap items-center gap-2 text-xs sm:text-sm">
            <Badge variant="outline" className="gap-1.5 border-white/40 text-white">
              <span aria-hidden className={cn("size-2 rounded-full bg-amber-200", connected && "bg-emerald-300")} />
              {connected ? "Bağlı" : data.configured ? "Bağlantı kontrolü gerekli" : "Hesap bağlı değil"}
            </Badge>
            {data.phone && <span className="tabular-nums">{data.phone}</span>}
            {data.configured && (
              <Link href="/admin/system-management/whatsapp/yapay-zeka" className="rounded-full focus-visible:outline focus-visible:outline-2">
                <Badge variant="outline" className="border-white/40 text-white hover:bg-white/15">
                  Yapay zekâ {data.ai_replies_enabled ? (data.ready ? "açık" : "bekliyor") : "kapalı"}
                </Badge>
              </Link>
            )}
          </div>
        )}
      </div>
      <WhatsappTabs />
    </header>
  );
}
