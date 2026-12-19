import { API_ENDPOINTS } from "@/endpoints/AdminApiEndPoints";
import { Routes } from "@/config/routes";
import { useMutation, useQuery } from "@tanstack/react-query";
import { useRouter } from "next/navigation";
import { useEffect, useRef } from "react";
import { toast } from "react-toastify";
import { BannerFormData, statusUpdateData } from "./banner.schema";
import {
  useBannerDeleteService,
  useBannerEditService,
  useBannerPlacementsReorderService,
  useBannerQueryService,
  useBannerSlotsService,
  useBannerStatusUpdateService,
  useBannerStoreService,
  useBannerUpdateService
} from "./banner.service";
import { BannerQueryOptions } from "./banner.type";


export const useBannerQuery = (
  options: Partial<BannerQueryOptions>
) => {
  const { findAll } = useBannerQueryService();
  const errorToastRef = useRef<string | null>(null);
  const { data, isPending, error, refetch, isFetching } = useQuery({
    queryKey: [API_ENDPOINTS.BANNER_LIST],
    queryFn: () => findAll(options),
    retry: false,
    refetchOnWindowFocus: false,
    ...options,
  });
  useEffect(() => {
    const errorToast = (error as any)?.response?.data?.message;
    if (error && errorToast !== errorToastRef.current) {
      errorToastRef.current = errorToast;
      toast?.error(`${errorToast}`, {
        onClose: () => {
          errorToastRef.current = null;
        },
      });
    }
  }, [error]);
  return {
    Banners: data?.data ?? {},
    error,
    isPending,
    refetch,
    isFetching,
  };
};

export const useBannerQueryById = (id: string) => {
  const { find } = useBannerEditService();
  const errorToastRef = useRef<string | null>(null);
  const { data, isPending, error, refetch, isFetching } = useQuery({
    queryKey: [API_ENDPOINTS.BANNER_EDIT, id],
    queryFn: () => find(id),
    refetchOnWindowFocus: false,
    enabled: !!id,
  });
  useEffect(() => {
    const errorToast = (error as any)?.response?.data?.message;
    if (error && errorToast !== errorToastRef.current) {
      errorToastRef.current = errorToast;
      toast?.error(`${errorToast}`, {
        onClose: () => {
          errorToastRef.current = null;
        },
      });
    }
  }, [error]);
  return {
    Banner: data?.data ?? {},
    error,
    isPending,
    refetch,
    isFetching,
  };
};

export const useBannerSlotsQuery = (days = 30) => {
  const { findAll } = useBannerSlotsService();
  const { data, isPending, error, refetch, isFetching } = useQuery({
    queryKey: [API_ENDPOINTS.BANNER_SLOTS, days],
    queryFn: () => findAll({ days }),
    retry: false,
    refetchOnWindowFocus: false,
  });
  return {
    slotsData: (data?.data ?? null) as {
      days?: number;
      slots?: Array<{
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
        items: Array<{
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
        }>;
      }>;
    } | null,
    error,
    isPending,
    refetch,
    isFetching,
  };
};

export const useBannerPlacementsReorderMutation = () => {
  const { create } = useBannerPlacementsReorderService();
  return useMutation({
    mutationFn: (payload: {
      slot_key: string;
      items: Array<{ placement_id: number; sort_order: number; columns?: number }>;
    }) => create(payload as unknown as Record<string, unknown>),
    onSuccess: (res) => {
      const msg =
        res?.data && typeof res.data.message === "string"
          ? res.data.message
          : "Banner sırası güncellendi.";
      toast.success(msg);
    },
    onError: () => {
      toast.error("Banner sırası güncellenemedi.");
    },
  });
};

export const useBannerStoreMutation = () => {
  const router = useRouter();
  const { create } = useBannerStoreService();
  return useMutation({
    mutationFn: (values: BannerFormData) => create(values),
    mutationKey: [API_ENDPOINTS.BANNER_ADD],
    onSuccess: async (data) => {
      if (Boolean(data?.data)) {
        
        toast.success(data?.data?.message);
        router.push(Routes.BannerList);
      } else {
        toast.error(data?.data?.message);
      }
    },
    onError: async (data) => {
      const errorText = (data as any)?.response?.data;
      toast.error(errorText?.message);
    },
  });
};
export const useBannerUpdateMutation = () => {
  const router = useRouter();
  const { update } = useBannerUpdateService();
  return useMutation({
    mutationFn: (values: BannerFormData) => update(values),
    mutationKey: [API_ENDPOINTS.BANNER_UPDATE],
    onSuccess: async (data) => {
      if (Boolean(data?.data)) {
        toast.success(data?.data?.message);
        router.push(Routes.BannerList);
      } else {
        toast.error(data?.data?.message);
      }
    },
    onError: async (data) => {
      const errorText = (data as any)?.response?.data;
      toast.error(errorText?.message);
    },
  });
};

export const useBannerStatusUpdate = () => {
  const { patchItem } = useBannerStatusUpdateService();

  return useMutation({
    mutationFn: (values: statusUpdateData) => patchItem(values),
    mutationKey: [API_ENDPOINTS.BANNER_STATUS_CHANGE],
    onSuccess: async (data) => {
      toast.success((data as any)?.data?.message);
    },
    onError: async (data) => {
      const errorText = (data as any)?.response?.data;
      toast.error(errorText?.message);
    },
  });
};
export const useBannerDelete = () => {
  const { delete: deleteItem } = useBannerDeleteService();
  return useMutation({
    mutationFn: (id: string) => deleteItem(id),
    mutationKey: [API_ENDPOINTS.BANNER_DELETE],
    onSuccess: async (data) => {
      toast.success((data as any)?.data?.message);
    },
    onError: async (data) => {
      const errorText = (data as any)?.response?.data;
      toast.error(errorText?.message);
    },
  });
};


