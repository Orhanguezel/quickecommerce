"use client";
import LoaderOverlay from "@/components/molecules/LoaderOverlay";
import BannerTable from "@/components/blocks/admin-section/promotional/banner/BannerTable";
import BannerLayoutManager from "@/components/blocks/admin-section/promotional/banner/BannerLayoutManager";
import { Button, Card, CardContent } from "@/components/ui";
import { Routes } from "@/config/routes";
import { Images, LayoutGrid, List } from "lucide-react";
import { useTranslations } from "next-intl";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { useEffect, useState } from "react";

const Banner = () => {
  const t = useTranslations();
  const pathname = usePathname();
  const [isLoading, setIsLoading] = useState(false);
  const [activeView, setActiveView] = useState<"list" | "layout">("list");

  useEffect(() => {
    setIsLoading(false);
  }, [pathname]);

  useEffect(() => {
    if (isLoading) {
      document.body.style.overflow = "hidden";
    } else {
      document.body.style.overflow = "auto";
    }
    return () => {
      document.body.style.overflow = "auto";
    };
  }, [isLoading]);
  return (
    <>
      <LoaderOverlay isLoading={isLoading} />
      <Card>
        <CardContent className="flex flex-wrap items-center justify-between gap-4 p-6">
          <div>
            <h1 className="text-lg md:text-2xl font-semibold text-black dark:text-white flex items-center gap-2">
              {" "}
              <Images /> {t("common.all_banner")}{" "}
            </h1>
          </div>
          <div className="flex flex-wrap items-center gap-2 justify-end">
            <div className="inline-flex rounded-lg border p-0.5">
              <button
                type="button"
                onClick={() => setActiveView("list")}
                className={`inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-medium ${
                  activeView === "list"
                    ? "bg-emerald-600 text-white"
                    : "text-slate-600 hover:text-slate-900"
                }`}
              >
                <List className="h-3.5 w-3.5" />
                Banner Listesi
              </button>
              <button
                type="button"
                onClick={() => setActiveView("layout")}
                className={`inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-medium ${
                  activeView === "layout"
                    ? "bg-emerald-600 text-white"
                    : "text-slate-600 hover:text-slate-900"
                }`}
              >
                <LayoutGrid className="h-3.5 w-3.5" />
                Ana Sayfa Yerleşim & Önizleme
              </button>
            </div>
            <Link href={Routes.addBanner}>
              <Button
                variant="outline"
                className="app-button"
                onClick={(e) => {
                  const isNewTab = e.metaKey || e.ctrlKey || e.button === 1;

                  if (!isNewTab) {
                    setIsLoading(true);
                  }
                }}
              >
                + {t("button.add_banner")}
              </Button>
            </Link>
          </div>
        </CardContent>
      </Card>

      {activeView === "layout" ? <BannerLayoutManager /> : <BannerTable />}
    </>
  );
};

export default Banner;
