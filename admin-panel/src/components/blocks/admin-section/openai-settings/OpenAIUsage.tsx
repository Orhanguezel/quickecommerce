"use client";

import { Button, Card, CardContent, Input } from "@/components/ui";
import { API_ENDPOINTS } from "@/endpoints/AdminApiEndPoints";
import { useBaseService } from "@/modules/core/base.service";
import { useQuery } from "@tanstack/react-query";
import { RefreshCw } from "lucide-react";
import { useLocale, useTranslations } from "next-intl";
import { useState } from "react";
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from "recharts";

type UsageTotals = {
  calls: number;
  completed: number;
  rejected: number;
  unconfirmed: number;
  input_tokens: number;
  cached_input_tokens: number;
  output_tokens: number;
  unpriced: number;
  estimated_usd: number;
};

type UsageMonth = {
  month: string;
  current_month: string;
  tracking_since: string | null;
  total: UsageTotals;
  days: (UsageTotals & { date: string })[];
};

const usageEndpoint = `${API_ENDPOINTS.OPEN_AI_SETTINGS}/usage`;
const metrics = ["calls", "tokens", "estimated_usd"] as const;
const summaryColumns = ["calls", "completed", "input_tokens", "output_tokens", "estimated_usd"] as const;
const tableColumns = [...summaryColumns, "cached_input_tokens", "rejected", "unconfirmed"] as const;

export default function OpenAIUsage() {
  const t = useTranslations("openai_management");
  const locale = useLocale();
  const [month, setMonth] = useState("");
  const [metric, setMetric] = useState<(typeof metrics)[number]>("calls");
  const { getAxiosInstance } = useBaseService(usageEndpoint);
  const { data: report, isPending, isFetching, isError, refetch } = useQuery({
    queryKey: [usageEndpoint, month],
    queryFn: async ({ signal }) => {
      const { data } = await getAxiosInstance().get<{ data: UsageMonth }>(usageEndpoint, {
        params: { month },
        signal,
      });
      return data.data;
    },
  });
  const currentMonth = report?.current_month ?? new Intl.DateTimeFormat("sv-SE", {
    timeZone: "Europe/Istanbul",
    year: "numeric",
    month: "2-digit",
  }).format(new Date());
  const integers = new Intl.NumberFormat(locale);
  const currency = new Intl.NumberFormat(locale, {
    style: "currency",
    currency: "USD",
    maximumFractionDigits: 9,
  });
  const formatDay = (day: string) => new Intl.DateTimeFormat(locale, {
    day: "2-digit", month: "2-digit", timeZone: "UTC",
  }).format(new Date(day));
  const readableDate = (day: string) => new Intl.DateTimeFormat(locale, {
    dateStyle: "long", timeZone: "UTC",
  }).format(new Date(day));
  const formatMetric = (name: string, value: number) =>
    name === "estimated_usd" ? currency.format(value) : integers.format(value);
  const chartDays = report?.days.map((day) => ({
    ...day,
    tokens: day.input_tokens + day.output_tokens,
  })) ?? [];
  const dailyRows = report?.days.filter((day) => day.calls > 0) ?? [];

  return (
    <div className="min-w-0 space-y-4">
      <Card>
        <CardContent className="flex flex-wrap items-end justify-between gap-4 p-4 md:p-5">
          <div>
            <h2 className="font-semibold">{t("overview")}</h2>
            <p className="mt-1 text-sm text-muted-foreground">{t("usage_scope")}</p>
          </div>
          <div className="flex flex-wrap items-end gap-2">
            <label className="block space-y-1 text-sm font-medium">
              <span>{t("month")}</span>
              <Input type="month" className="min-w-36" value={month || currentMonth} max={currentMonth}
                onChange={(event) => setMonth(event.target.value)} />
            </label>
            <Button type="button" variant="outline" disabled={isFetching} onClick={() => refetch()}>
              <RefreshCw className={`mr-2 size-4 ${isFetching ? "animate-spin" : ""}`} />{t("refresh")}
            </Button>
          </div>
        </CardContent>
      </Card>

      {isPending && <p role="status" className="py-5 text-sm text-muted-foreground">{t("loading")}</p>}
      {isError && <p role="alert" className="py-5 text-sm text-destructive">{t("error")}</p>}

      {report && (
        <>
          <div className="grid grid-cols-2 gap-3 xl:grid-cols-5">
            {summaryColumns.map((key) => (
              <Card key={key}>
                <CardContent className="p-4">
                  <p className="text-xs font-medium text-muted-foreground">{t(key)}</p>
                  <p className="mt-2 break-all text-xl font-semibold tabular-nums">{formatMetric(key, report.total[key])}</p>
                </CardContent>
              </Card>
            ))}
          </div>
          <Card>
            <CardContent className="space-y-4 p-4 md:p-5">
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                  <h3 className="font-semibold">{t("chart")}</h3>
                  <p className="mt-1 text-sm text-muted-foreground">{t("chart_scope", { metric: t(metric) })}</p>
                </div>
                <div role="group" aria-label={t("metric")} className="flex flex-wrap gap-2">
                  {metrics.map((name) => (
                    <Button key={name} type="button" size="sm" variant={metric === name ? "default" : "outline"}
                      aria-pressed={metric === name} onClick={() => setMetric(name)}>
                      {t(name)}
                    </Button>
                  ))}
                </div>
              </div>
              {report.total.calls > 0 ? (
                <div role="img" aria-label={t("chart_scope", { metric: t(metric) })} className="h-60 min-w-0">
                  <ResponsiveContainer width="100%" height="100%">
                    <BarChart data={chartDays} margin={{ top: 8, right: 12, bottom: 0, left: 0 }}>
                      <CartesianGrid vertical={false} stroke="currentColor" opacity={0.12} />
                      <XAxis dataKey="date" tickFormatter={formatDay} minTickGap={20} fontSize={11} />
                      <YAxis width={metric === "estimated_usd" ? 83 : 53} fontSize={11}
                        allowDecimals={metric === "estimated_usd"}
                        tickFormatter={(value: number) => formatMetric(metric, value)} />
                      <Tooltip
                        wrapperClassName="text-slate-950"
                        labelFormatter={(value) => readableDate(String(value))}
                        formatter={(value) => [formatMetric(metric, Number(value)), t(metric)]}
                      />
                      <Bar dataKey={metric} fill="#167443" maxBarSize={28} radius={[4, 4, 0, 0]} isAnimationActive={false} />
                    </BarChart>
                  </ResponsiveContainer>
                </div>
              ) : (
                <p className="rounded-md border border-dashed py-12 text-center text-sm text-muted-foreground">{t("empty")}</p>
              )}
              {report.tracking_since && <p className="text-xs text-muted-foreground">
                {t("tracking_since", { date: readableDate(report.tracking_since) })}
              </p>}
              {report.total.unpriced + report.total.unconfirmed > 0 && <p className="text-sm text-muted-foreground">
                {t("unknown_cost", { count: report.total.unpriced + report.total.unconfirmed })}
              </p>}
            </CardContent>
          </Card>

          {dailyRows.length > 0 && (
            <Card>
              <CardContent className="p-4 md:p-5">
                <h3 className="mb-3 font-semibold">{t("daily")}</h3>
                <div className="overflow-x-auto rounded-md border">
                  <table className="w-full whitespace-nowrap text-left text-sm">
                    <thead className="bg-muted text-xs text-muted-foreground">
                      <tr>
                        <th scope="col" className="px-3 py-3">{t("date")}</th>
                        {tableColumns.map((key) => <th key={key} scope="col" className="px-3 py-3 text-right">{t(key)}</th>)}
                      </tr>
                    </thead>
                    <tbody>
                      {dailyRows.map((day) => (
                        <tr key={day.date} className="border-t">
                          <th scope="row" className="px-3 py-3 font-medium">{readableDate(day.date)}</th>
                          {tableColumns.map((key) => <td key={key} className="px-3 py-3 text-right tabular-nums">{formatMetric(key, day[key])}</td>)}
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </CardContent>
            </Card>
          )}
        </>
      )}
    </div>
  );
}
