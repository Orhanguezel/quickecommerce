import { useBaseService } from "@/lib/base-service";
import type { BannerGroupedResponse, BannerSlotsResponse } from "./banner.type";

export const useBannerService = () => {
  return useBaseService<BannerGroupedResponse>("/banner-list");
};

export const useBannerSlotsService = () => {
  return useBaseService<BannerSlotsResponse>("/banners/slots");
};
