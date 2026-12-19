"use client";

import { useEffect, useState } from "react";
import Link from "next/link";
import {
  DndContext,
  PointerSensor,
  closestCenter,
  useSensor,
  useSensors,
  type DragEndEvent,
} from "@dnd-kit/core";
import {
  SortableContext,
  arrayMove,
  useSortable,
  verticalListSortingStrategy,
} from "@dnd-kit/sortable";
import { CSS } from "@dnd-kit/utilities";
import {
  BarChart3,
  GripVertical,
  LayoutGrid,
  Monitor,
  Pencil,
  RefreshCw,
  Smartphone,
} from "lucide-react";
import { Button, Card, CardContent } from "@/components/ui";
import { Routes } from "@/config/routes";
import {
  useBannerPlacementsReorderMutation,
  useBannerSlotsQuery,
} from "@/modules/admin-section/promotional/banner/banner.action";

interface SlotBannerItem {
  placement_id: number;
  banner_id: number;
  title: string;
  thumbnail_image_url?: string | null;
  mobile_image_url?: string | null;
  background_color?: string | null;
  redirect_url?: string | null;
  theme_name?: string | null;
  slot_key: string;
  sort_order: number;
  columns: number;
  device_visibility: string;
  target_audience: string;
  status: number;
  banner_status: number;
  starts_at?: string | null;
  ends_at?: string | null;
  impressions: number;
  clicks: number;
  ctr: number;
}

interface SlotDefinition {
  key: string;
  label: string;
  description: string;
  desktop_hint: string;
  mobile_hint: string;
  default_columns: number;
  max_columns: number;
  order: number;
  impressions: number;
  clicks: number;
  ctr: number;
  items: SlotBannerItem[];
}

const AUDIENCE_LABEL: Record<string, string> = {
  all: "Tümü",
  guest: "Misafir",
  authenticated: "Üye",
};

const DEVICE_LABEL: Record<string, string> = {
  all: "Tüm Cihazlar",
  desktop: "Masaüstü",
  mobile: "Mobil",
};

function SortableBannerRow({
  item,
  previewDevice,
}: {
  item: SlotBannerItem;
  previewDevice: "desktop" | "mobile";
}) {
  const { attributes, listeners, setNodeRef, transform, transition, isDragging } =
    useSortable({ id: item.placement_id });

  const style = {
    transform: CSS.Transform.toString(transform),
    transition,
  };

  const hiddenInPreview =
    (previewDevice === "desktop" && item.device_visibility === "mobile") ||
    (previewDevice === "mobile" && item.device_visibility === "desktop");

  const imgSrc =
    previewDevice === "mobile"
      ? item.mobile_image_url || item.thumbnail_image_url
      : item.thumbnail_image_url;

  return (
    <div
      ref={setNodeRef}
      style={style}
      className={`flex items-center gap-3 rounded-lg border bg-white p-3 transition dark:bg-slate-900 ${
        isDragging ? "z-10 shadow-lg ring-2 ring-emerald-500" : "border-slate-200 dark:border-slate-700"
      } ${hiddenInPreview ? "opacity-50" : ""}`}
    >
      <button
        type="button"
        className="cursor-grab text-slate-400 hover:text-slate-700 active:cursor-grabbing"
        aria-label="Sıralamak için sürükleyin"
        {...attributes}
        {...listeners}
      >
        <GripVertical className="h-4 w-4" />
      </button>

      <div
        className="flex h-12 w-20 shrink-0 items-center justify-center overflow-hidden rounded border border-slate-200"
        style={{ backgroundColor: item.background_color || "#F8FAFC" }}
      >
        {imgSrc ? (
          // eslint-disable-next-line @next/next/no-img-element
          <img
            src={imgSrc}
            alt={item.title}
            className="h-full w-full object-contain"
          />
        ) : (
          <LayoutGrid className="h-4 w-4 text-slate-400" />
        )}
      </div>

      <div className="min-w-0 flex-1">
        <div className="flex flex-wrap items-center gap-2">
          <span className="truncate text-sm font-semibold text-slate-900 dark:text-slate-100">
            #{item.banner_id} · {item.title}
          </span>
          <span
            className={`rounded-full px-2 py-0.5 text-[11px] font-medium ${
              item.status === 1 && item.banner_status === 1
                ? "bg-emerald-50 text-emerald-700"
                : "bg-slate-100 text-slate-500"
            }`}
          >
            {item.status === 1 && item.banner_status === 1 ? "Aktif" : "Pasif"}
          </span>
          <span className="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] text-slate-600 dark:bg-slate-800 dark:text-slate-300">
            {DEVICE_LABEL[item.device_visibility] || item.device_visibility}
          </span>
          <span className="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] text-slate-600 dark:bg-slate-800 dark:text-slate-300">
            {AUDIENCE_LABEL[item.target_audience] || item.target_audience}
          </span>
          <span className="rounded bg-blue-50 px-1.5 py-0.5 text-[11px] text-blue-700">
            {item.columns} sütun
          </span>
        </div>

        <div className="mt-1 flex flex-wrap items-center gap-3 text-xs text-slate-500">
          <span>Gösterim: {item.impressions}</span>
          <span>Tıklama: {item.clicks}</span>
          <span>CTR: %{item.ctr}</span>
          {item.starts_at ? <span>Başlangıç: {item.starts_at.slice(0, 16)}</span> : null}
          {item.ends_at ? <span>Bitiş: {item.ends_at.slice(0, 16)}</span> : null}
        </div>
      </div>

      <Link href={`${Routes.editBanner}/${item.banner_id}`}>
        <Button type="button" variant="outline" size="sm" className="gap-1">
          <Pencil className="h-3.5 w-3.5" />
          Düzenle
        </Button>
      </Link>
    </div>
  );
}

export default function BannerLayoutManager() {
  const [days, setDays] = useState(30);
  const [previewDevice, setPreviewDevice] = useState<"desktop" | "mobile">("desktop");
  const { slotsData, isPending, refetch, isFetching } = useBannerSlotsQuery(days);
  const reorderMutation = useBannerPlacementsReorderMutation();
  const [localSlots, setLocalSlots] = useState<SlotDefinition[]>([]);

  useEffect(() => {
    if (slotsData?.slots) {
      setLocalSlots(slotsData.slots);
    }
  }, [slotsData]);

  const sensors = useSensors(useSensor(PointerSensor, { activationConstraint: { distance: 6 } }));

  const handleDragEnd = (slotKey: string) => (event: DragEndEvent) => {
    const { active, over } = event;
    if (!over || active.id === over.id) return;

    const targetSlot = localSlots.find((s) => s.key === slotKey);
    if (!targetSlot) return;

    const oldIndex = targetSlot.items.findIndex((i) => i.placement_id === active.id);
    const newIndex = targetSlot.items.findIndex((i) => i.placement_id === over.id);
    if (oldIndex < 0 || newIndex < 0) return;

    const reordered = arrayMove(targetSlot.items, oldIndex, newIndex).map((item, idx) => ({
      ...item,
      sort_order: idx,
    }));

    setLocalSlots((prev) =>
      prev.map((slot) => (slot.key === slotKey ? { ...slot, items: reordered } : slot))
    );

    reorderMutation.mutate({
      slot_key: slotKey,
      items: reordered.map((item, idx) => ({
        placement_id: item.placement_id,
        sort_order: idx,
        columns: item.columns,
      })),
    });
  };

  if (isPending && localSlots.length === 0) {
    return (
      <Card className="mt-4">
        <CardContent className="p-8 text-center text-sm text-slate-500">
          Ana sayfa yerleşim haritası yükleniyor...
        </CardContent>
      </Card>
    );
  }

  return (
    <div className="mt-4 space-y-4">
      <Card>
        <CardContent className="flex flex-wrap items-center justify-between gap-3 p-4">
          <div className="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300">
            <BarChart3 className="h-4 w-4 text-emerald-600" />
            <span>
              Bannerları kendi konumu içinde sürükleyip bırakarak sırasını anında kaydedebilirsiniz.
            </span>
          </div>

          <div className="flex flex-wrap items-center gap-2">
            <div className="inline-flex rounded-lg border p-0.5">
              <button
                type="button"
                onClick={() => setPreviewDevice("desktop")}
                className={`inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-medium ${
                  previewDevice === "desktop"
                    ? "bg-emerald-600 text-white"
                    : "text-slate-600 hover:text-slate-900"
                }`}
              >
                <Monitor className="h-3.5 w-3.5" />
                Masaüstü
              </button>
              <button
                type="button"
                onClick={() => setPreviewDevice("mobile")}
                className={`inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-medium ${
                  previewDevice === "mobile"
                    ? "bg-emerald-600 text-white"
                    : "text-slate-600 hover:text-slate-900"
                }`}
              >
                <Smartphone className="h-3.5 w-3.5" />
                Mobil
              </button>
            </div>

            <select
              value={days}
              onChange={(e) => setDays(Number(e.target.value))}
              className="rounded-md border border-slate-300 bg-white px-2.5 py-1 text-xs dark:border-slate-700 dark:bg-slate-900"
            >
              <option value={7}>Son 7 gün</option>
              <option value={30}>Son 30 gün</option>
              <option value={90}>Son 90 gün</option>
            </select>

            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={() => void refetch()}
              disabled={isFetching}
              className="gap-1"
            >
              <RefreshCw className={`h-3.5 w-3.5 ${isFetching ? "animate-spin" : ""}`} />
              Yenile
            </Button>
          </div>
        </CardContent>
      </Card>

      <div className={previewDevice === "mobile" ? "mx-auto max-w-md space-y-4" : "space-y-4"}>
        {localSlots.map((slot) => (
          <Card key={slot.key}>
            <CardContent className="p-4">
              <div className="mb-3 flex flex-wrap items-start justify-between gap-2 border-b pb-3">
                <div>
                  <div className="flex items-center gap-2">
                    <h2 className="text-sm font-bold text-slate-900 dark:text-slate-100">
                      {slot.label}
                    </h2>
                    <code className="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                      {slot.key}
                    </code>
                    <span className="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-700">
                      {slot.items.length} banner
                    </span>
                  </div>
                  <p className="mt-1 text-xs text-slate-500">
                    {slot.description} ·{" "}
                    <span className="font-medium">
                      {previewDevice === "mobile" ? slot.mobile_hint : slot.desktop_hint}
                    </span>
                  </p>
                </div>

                <div className="flex items-center gap-3 text-xs text-slate-600 dark:text-slate-300">
                  <span>Gösterim: {slot.impressions}</span>
                  <span>Tıklama: {slot.clicks}</span>
                  <span className="font-semibold text-emerald-700">CTR: %{slot.ctr}</span>
                </div>
              </div>

              {slot.items.length === 0 ? (
                <div className="rounded-lg border border-dashed border-slate-300 p-4 text-center text-xs text-slate-500">
                  Bu konumda henüz atanmış banner yok. Banner eklerken veya düzenlerken{" "}
                  <strong>{slot.label}</strong> konumunu seçebilirsiniz.
                </div>
              ) : (
                <DndContext
                  sensors={sensors}
                  collisionDetection={closestCenter}
                  onDragEnd={handleDragEnd(slot.key)}
                >
                  <SortableContext
                    items={slot.items.map((item) => item.placement_id)}
                    strategy={verticalListSortingStrategy}
                  >
                    <div className="space-y-2">
                      {slot.items.map((item) => (
                        <SortableBannerRow
                          key={item.placement_id}
                          item={item}
                          previewDevice={previewDevice}
                        />
                      ))}
                    </div>
                  </SortableContext>
                </DndContext>
              )}
            </CardContent>
          </Card>
        ))}
      </div>
    </div>
  );
}
