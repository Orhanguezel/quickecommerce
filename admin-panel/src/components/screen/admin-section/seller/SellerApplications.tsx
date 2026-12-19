"use client";
import SellerApplicationTable from "@/components/blocks/admin-section/seller/SellerApplicationTable";
import { AppSelect } from "@/components/blocks/common";
import { Button, Card, CardContent, Input } from "@/components/ui";
import { Routes } from "@/config/routes";
import { useSellerApplicationMetricsQuery } from "@/modules/admin-section/seller/seller-application.action";
import { ClipboardList } from "lucide-react";
import { useTranslations } from "next-intl";
import Link from "next/link";
import React, { useState } from "react";

const SellerApplications = () => {
  const t = useTranslations();
  const statusOptions = [
    { label: "Beklemede", value: "0" },
    { label: "İncelemede", value: "3" },
    { label: "Eksik Belge", value: "4" },
    { label: "Yeniden İnceleme", value: "5" },
    { label: "Onaylandı", value: "1" },
    { label: "Reddedildi", value: "2" },
    { label: "Askıda", value: "6" },
  ];
  const [searchQuery, setSearchQuery] = useState("");
  const [searchValue, setSearchValue] = useState("");
  const [statusFilter, setStatusFilter] = useState<string>("");
  const { metrics } = useSellerApplicationMetricsQuery(90);

  const handleSearchInputChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    setSearchQuery(e.target.value);
  };

  const handleSearchButtonClick = () => {
    setSearchValue(searchQuery);
  };

  const handleKeyDown = (event: { key: string }) => {
    if (event.key === "Enter") {
      handleSearchButtonClick();
    }
  };

  const handleSelectStatus = (value: string) => {
    if (value === "none") {
      setStatusFilter("");
    } else {
      setStatusFilter(String(value));
    }
  };

  React.useEffect(() => {
    if (searchQuery.trim() === "") {
      setSearchValue("");
    }
  }, [searchQuery]);

  return (
    <div className="space-y-4">
      <Card>
        <CardContent className="flex flex-col lg:flex-row items-center justify-between p-2 lg:p-4">
          <div className="mb-4 lg:mb-0">
            <h1 className="text-lg md:text-2xl font-semibold text-black dark:text-white flex items-center gap-2">
              <ClipboardList /> Satıcı Başvuruları
            </h1>
          </div>
          <div className="flex flex-col lg:flex-row items-start lg:items-center gap-2">
            <div className="flex flex-col md:flex-row gap-2 items-start md:items-center">
              <AppSelect
                placeholder={t("place_holder.select_status")}
                value={String(statusFilter)}
                onSelect={handleSelectStatus}
                groups={statusOptions}
                customClass="w-full md:w-48"
              />
              <div className="flex items-center">
                <Input
                  type="text"
                  placeholder="Takip kodu, şirket, isim veya e-posta..."
                  value={searchQuery}
                  onKeyDown={handleKeyDown}
                  onChange={handleSearchInputChange}
                  className="mx-0 lg:mx-2 app-input"
                />
                <Button
                  variant="outline"
                  onClick={handleSearchButtonClick}
                  className="app-button ml-2 lg:ml-0"
                >
                  {t("button.search")}
                </Button>
              </div>
            </div>
            <Link href={Routes.SellerList}>
              <Button variant="outline" className="app-button">
                Satıcı Listesi
              </Button>
            </Link>
          </div>
        </CardContent>
      </Card>

      {metrics && (
        <div className="grid grid-cols-2 gap-3 md:grid-cols-3 lg:grid-cols-6">
          <MetricCard
            label={`Başvuru (${metrics.period_days}g)`}
            value={String(metrics.total_applications)}
          />
          <MetricCard
            label="Onay Oranı"
            value={`%${metrics.approval_rate_pct}`}
          />
          <MetricCard
            label="Ort. İnceleme"
            value={metrics.avg_review_hours !== null ? `${metrics.avg_review_hours} sa` : "-"}
          />
          <MetricCard
            label="Mağaza Kuran"
            value={String(metrics.funnel.store_created)}
          />
          <MetricCard
            label="İlk Ürün Listeleyen"
            value={String(metrics.funnel.first_product_listed)}
          />
          <MetricCard
            label="İlk Satış Yapan"
            value={String(metrics.funnel.first_sale_completed)}
          />
        </div>
      )}

      <SellerApplicationTable
        searchValue={searchValue}
        status={statusFilter}
      />
    </div>
  );
};

const MetricCard = ({ label, value }: { label: string; value: string }) => (
  <Card>
    <CardContent className="p-3">
      <p className="text-xs text-gray-500 dark:text-gray-400">{label}</p>
      <p className="mt-1 text-lg font-bold text-gray-900 dark:text-white">{value}</p>
    </CardContent>
  </Card>
);

export default SellerApplications;
