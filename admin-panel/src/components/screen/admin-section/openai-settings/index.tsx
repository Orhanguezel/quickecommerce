"use client";

import OpenAISettingsForm from "@/components/blocks/admin-section/openai-settings/OpenAISettingsForm";
import OpenAIUsage from "@/components/blocks/admin-section/openai-settings/OpenAIUsage";
import { Button, Card, CardContent, Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui";
import { Link } from "@/routing";
import { BarChart3, MessagesSquare, Settings2 } from "lucide-react";
import { useTranslations } from "next-intl";
import { useState } from "react";

export default function OpenAISettings() {
  const t = useTranslations("openai_management");
  const [tab, setTab] = useState("usage");

  return (
    <div className="space-y-4">
      <Card>
        <CardContent className="flex flex-wrap items-center justify-between gap-4 p-4 md:p-5">
          <div>
            <h1 className="text-xl font-semibold md:text-2xl">{t("title")}</h1>
            <p className="mt-1 text-sm text-muted-foreground">{t("description")}</p>
          </div>
          <Button asChild variant="outline">
            <Link href="/admin/chat/settings"><MessagesSquare className="mr-2 size-4" />{t("chat_settings")}</Link>
          </Button>
        </CardContent>
      </Card>
      <Tabs value={tab} onValueChange={setTab}>
        <TabsList aria-label={t("title")} className="grid h-auto w-full grid-cols-2 md:w-80">
          <TabsTrigger value="usage" className="justify-center gap-2"><BarChart3 className="size-4" />{t("usage")}</TabsTrigger>
          <TabsTrigger value="settings" className="justify-center gap-2"><Settings2 className="size-4" />{t("settings")}</TabsTrigger>
        </TabsList>
        <TabsContent value="usage" className="mt-4">
          {tab === "usage" && <OpenAIUsage />}
        </TabsContent>
        <TabsContent value="settings">
          {tab === "settings" && <OpenAISettingsForm />}
        </TabsContent>
      </Tabs>
    </div>
  );
}
