"use client";

import { useQuery } from "@tanstack/react-query";
import { useBaseService } from "@/lib/base-service";
import { API_ENDPOINTS } from "@/endpoints/api-endpoints";
import type { Product } from "@/modules/product/product.type";

export interface PersonalOrderSummary {
  id: number;
  invoice_number: string;
  status: string;
  status_label: string;
  order_amount: number;
  created_at: string | null;
}

export interface PersonalCouponSummary {
  id: number;
  code: string;
  title: string;
  discount_type: string;
  discount: number;
  min_order_value: number;
  max_discount: number | null;
  end_date: string | null;
  is_personal: boolean;
}

export interface PersonalInterestCategory {
  id: number;
  name: string;
  slug: string;
}

export interface PersonalHomeSummary {
  greeting_name: string;
  latest_order: PersonalOrderSummary | null;
  active_order_count: number;
  wishlist_count: number;
  loyalty: {
    enabled: boolean;
    available_points: number;
    pending_points: number;
  };
  coupons: PersonalCouponSummary[];
  interest_categories: PersonalInterestCategory[];
  recommended_products: Product[];
}

interface PersonalHomeSummaryResponse {
  status: boolean;
  data: PersonalHomeSummary;
}

export function usePersonalHomeSummaryQuery(enabled: boolean) {
  const endpoint = API_ENDPOINTS.HOME_PERSONAL_SUMMARY;
  const { getAxiosInstance } = useBaseService(endpoint);

  return useQuery({
    queryKey: [endpoint],
    enabled,
    staleTime: 60_000,
    retry: false,
    queryFn: async ({ signal }) => {
      const res = await getAxiosInstance().get<PersonalHomeSummaryResponse>(endpoint, {
        signal,
      });
      return res.data.data;
    },
  });
}
