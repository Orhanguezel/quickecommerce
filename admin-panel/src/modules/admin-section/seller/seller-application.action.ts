import { API_ENDPOINTS } from "@/endpoints/AdminApiEndPoints";
import { useMutation, useQuery } from "@tanstack/react-query";
import { toast } from "react-toastify";
import {
  useSellerApplicationListService,
  useSellerApplicationDetailsService,
  useSellerApplicationMetricsService,
  useSellerApplicationApproveService,
  useSellerApplicationRejectService,
  useSellerApplicationUnderReviewService,
  useSellerApplicationRequestDocsService,
  useSellerApplicationSuspendService,
  useSellerApplicationInternalNoteService,
  useSellerApplicationCategoriesService,
  useSellerApplicationDocumentService,
  useSellerApplicationRetrySubMerchantService,
} from "./seller-application.service";
import type {
  SellerApplication,
  SellerApplicationMetrics,
  SellerApplicationQueryOptions,
} from "./seller-application.type";

interface ApiErrorShape {
  response?: {
    data?: {
      message?: string;
    };
  };
}

function extractErrorMessage(err: unknown, fallback: string): string {
  const apiErr = err as ApiErrorShape;
  return apiErr?.response?.data?.message || fallback;
}

export const useSellerApplicationListQuery = (
  options: Partial<SellerApplicationQueryOptions>
) => {
  const { findAll } = useSellerApplicationListService();

  const { data, isPending, error, refetch, isFetching } = useQuery({
    queryKey: [API_ENDPOINTS.ADMIN_SELLER_APPLICATION_LIST, options],
    queryFn: () => findAll(options),
  });

  return {
    applicationList: (data as { data?: Record<string, unknown> } | undefined)?.data ?? {},
    error,
    isPending,
    refetch,
    isFetching,
  };
};

export const useSellerApplicationMetricsQuery = (days = 90) => {
  const { findAll } = useSellerApplicationMetricsService();

  const { data, isPending, error, refetch } = useQuery({
    queryKey: [API_ENDPOINTS.ADMIN_SELLER_APPLICATION_METRICS, days],
    queryFn: () => findAll({ days }),
    refetchOnWindowFocus: false,
  });

  const payload = (data as { data?: { metrics?: SellerApplicationMetrics } } | undefined)?.data;

  return {
    metrics: payload?.metrics ?? null,
    error,
    isPending,
    refetch,
  };
};

export const useSellerApplicationDetailsQuery = (id: string) => {
  const { find } = useSellerApplicationDetailsService();

  const { data, isPending, error, refetch, isFetching } = useQuery({
    queryKey: [API_ENDPOINTS.ADMIN_SELLER_APPLICATION_DETAILS, id],
    queryFn: () => find(id),
    refetchOnWindowFocus: false,
    enabled: !!id,
  });

  const payload = (data as { data?: { application?: SellerApplication } } | undefined)?.data;

  return {
    application: payload?.application ?? null,
    error,
    isPending,
    refetch,
    isFetching,
  };
};

export const useSellerApplicationApprove = () => {
  const { patchItem } = useSellerApplicationApproveService();
  return useMutation({
    mutationFn: (values: {
      id: string;
      admin_note?: string;
      allowed_category_ids?: number[];
    }) => patchItem(values),
    mutationKey: [API_ENDPOINTS.ADMIN_SELLER_APPLICATION_APPROVE],
    onSuccess: (data) => {
      const msg = (data as { data?: { message?: string } })?.data?.message;
      toast.success(msg || "Satıcı başvurusu onaylandı.");
    },
    onError: (err) => {
      toast.error(extractErrorMessage(err, "Onay işlemi sırasında hata oluştu."));
    },
  });
};

export const useSellerApplicationReject = () => {
  const { patchItem } = useSellerApplicationRejectService();
  return useMutation({
    mutationFn: (values: { id: string; admin_note: string }) =>
      patchItem(values),
    mutationKey: [API_ENDPOINTS.ADMIN_SELLER_APPLICATION_REJECT],
    onSuccess: (data) => {
      const msg = (data as { data?: { message?: string } })?.data?.message;
      toast.success(msg || "Satıcı başvurusu reddedildi.");
    },
    onError: (err) => {
      toast.error(extractErrorMessage(err, "Reddetme işlemi sırasında hata oluştu."));
    },
  });
};

export const useSellerApplicationUnderReview = () => {
  const { patchItem } = useSellerApplicationUnderReviewService();
  return useMutation({
    mutationFn: (values: { id: string; internal_note?: string }) =>
      patchItem(values),
    mutationKey: [API_ENDPOINTS.ADMIN_SELLER_APPLICATION_UNDER_REVIEW],
    onSuccess: (data) => {
      const msg = (data as { data?: { message?: string } })?.data?.message;
      toast.success(msg || "Başvuru incelemeye alındı.");
    },
    onError: (err) => {
      toast.error(extractErrorMessage(err, "İncelemeye alma işlemi başarısız oldu."));
    },
  });
};

export const useSellerApplicationRequestDocs = () => {
  const { patchItem } = useSellerApplicationRequestDocsService();
  return useMutation({
    mutationFn: (values: {
      id: string;
      admin_note: string;
      missing_docs_list?: string[];
    }) => patchItem(values),
    mutationKey: [API_ENDPOINTS.ADMIN_SELLER_APPLICATION_REQUEST_DOCS],
    onSuccess: (data) => {
      const msg = (data as { data?: { message?: string } })?.data?.message;
      toast.success(msg || "Eksik belge talebi kaydedildi.");
    },
    onError: (err) => {
      toast.error(extractErrorMessage(err, "Eksik belge talebi gönderilemedi."));
    },
  });
};

export const useSellerApplicationSuspend = () => {
  const { patchItem } = useSellerApplicationSuspendService();
  return useMutation({
    mutationFn: (values: { id: string; admin_note: string }) =>
      patchItem(values),
    mutationKey: [API_ENDPOINTS.ADMIN_SELLER_APPLICATION_SUSPEND],
    onSuccess: (data) => {
      const msg = (data as { data?: { message?: string } })?.data?.message;
      toast.success(msg || "Satıcı başvurusu askıya alındı.");
    },
    onError: (err) => {
      toast.error(extractErrorMessage(err, "Askıya alma işlemi başarısız oldu."));
    },
  });
};

export const useSellerApplicationInternalNote = () => {
  const { patchItem } = useSellerApplicationInternalNoteService();
  return useMutation({
    mutationFn: (values: { id: string; internal_note: string }) =>
      patchItem(values),
    mutationKey: [API_ENDPOINTS.ADMIN_SELLER_APPLICATION_INTERNAL_NOTE],
    onSuccess: (data) => {
      const msg = (data as { data?: { message?: string } })?.data?.message;
      toast.success(msg || "İç not güncellendi.");
    },
    onError: (err) => {
      toast.error(extractErrorMessage(err, "İç not kaydedilemedi."));
    },
  });
};

export const useSellerApplicationCategories = () => {
  const { patchItem } = useSellerApplicationCategoriesService();
  return useMutation({
    mutationFn: (values: { id: string; allowed_category_ids: number[] }) =>
      patchItem(values),
    mutationKey: [API_ENDPOINTS.ADMIN_SELLER_APPLICATION_CATEGORIES],
    onSuccess: (data) => {
      const msg = (data as { data?: { message?: string } })?.data?.message;
      toast.success(msg || "Kategori izinleri güncellendi.");
    },
    onError: (err) => {
      toast.error(extractErrorMessage(err, "Kategori izinleri kaydedilemedi."));
    },
  });
};

export const useSellerApplicationDocumentReview = () => {
  const { getAxiosInstance } = useSellerApplicationDocumentService();
  return useMutation({
    mutationFn: async (values: {
      docId: number;
      status: "approved" | "rejected" | "pending";
      review_note?: string;
    }) => {
      const axiosInstance = getAxiosInstance();
      return axiosInstance.patch(
        `${API_ENDPOINTS.ADMIN_SELLER_APPLICATION_DOCUMENTS}/${values.docId}/review`,
        {
          status: values.status,
          review_note: values.review_note,
        }
      );
    },
    onSuccess: () => {
      toast.success("Belge inceleme durumu güncellendi.");
    },
    onError: (err) => {
      toast.error(extractErrorMessage(err, "Belge durumu güncellenemedi."));
    },
  });
};

/**
 * KYC zaten APPROVED ama iyzico_sub_merchant_key boş olduğunda
 * sub-merchant'ı yeniden oluşturma denemesi.
 */
export const useSellerApplicationRetrySubMerchant = () => {
  const { create } = useSellerApplicationRetrySubMerchantService();
  return useMutation({
    mutationFn: (values: { id: string }) => create(values),
    mutationKey: [API_ENDPOINTS.ADMIN_SELLER_APPLICATION_RETRY_SUBMERCHANT],
    onSuccess: (data) => {
      const msg = (data as { data?: { message?: string } })?.data?.message;
      toast.success(msg || "Sub-merchant oluşturuldu.");
    },
    onError: (err) => {
      toast.error(extractErrorMessage(err, "Sub-merchant oluşturulamadı."));
    },
  });
};
