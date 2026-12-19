export type BannerSlotKey =
  | "hero_side_cards"
  | "above_categories"
  | "below_categories"
  | "below_assistant"
  | "above_personal_recs"
  | "promo_showcase"
  | "between_product_groups"
  | "before_brands_stores"
  | "after_brands_stores"
  | "page_bottom";

export interface BannerPlacement {
  id: number;
  slot_key: BannerSlotKey;
  sort_order: number;
  columns: number;
  device_visibility: "all" | "desktop" | "mobile";
  target_audience: "all" | "guest" | "authenticated";
  status: number;
  starts_at?: string | null;
  ends_at?: string | null;
}

export interface Banner {
  id: number;
  order?: number;
  desktop_row?: number;
  desktop_columns?: number;
  type: string;
  title: string;
  title_color?: string;
  description?: string;
  description_color?: string;
  button_text?: string;
  button_text_color?: string;
  button_hover_color?: string;
  button_color?: string;
  background_image?: string;
  background_color?: string;
  thumbnail_image?: string;
  mobile_image?: string | null;
  redirect_url?: string;
  location: string;
  starts_at?: string | null;
  ends_at?: string | null;
  target_audience?: "all" | "guest" | "authenticated";
  device_visibility?: "all" | "desktop" | "mobile";
  campaign_type?: string | null;
  campaign_id?: number | null;
  placements?: BannerPlacement[];
  status: number;
}

export interface BannerSlotItem extends Banner {
  placement_id: number;
  slot_key: BannerSlotKey;
  sort_order: number;
  columns: number;
  device_visibility: "all" | "desktop" | "mobile";
  target_audience: "all" | "guest" | "authenticated";
}

export interface BannerSlotsResponse {
  slots: Array<{
    key: BannerSlotKey;
    label: string;
    description: string;
    desktop_hint: string;
    mobile_hint: string;
    default_columns: number;
    max_columns: number;
    order: number;
  }>;
  placements: Record<BannerSlotKey, BannerSlotItem[]>;
}

/** API returns banners grouped by type: { banner_one: [...], banner_two: [...] } */
export interface BannerGroupedResponse {
  [type: string]: Banner[];
}
