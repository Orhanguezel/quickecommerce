"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useBaseService } from "@/lib/base-service";
import { API_ENDPOINTS } from "@/endpoints/api-endpoints";
import { useAuthStore } from "@/stores/auth-store";
import type { Order, OrderDetailResponse, OrderListResponse, PaymentSummary, ReturnShipment } from "./order.type";

// --- Order List ---

export function useOrderListQuery(params: {
  page?: number;
  status?: string;
  search?: string;
  group?: "shipping" | "returns";
  period?: "3m" | "12m" | "all";
}, enabled = true) {
  const { getAxiosInstance } = useBaseService<Order[]>(API_ENDPOINTS.ORDERS);

  const customerId = useAuthStore(state => state.user?.id);
  return useQuery({
    queryKey: ["orders", customerId, params],
    enabled,
    queryFn: async () => {
      const res = await getAxiosInstance().get<OrderListResponse>(
        API_ENDPOINTS.ORDERS,
        {
          params: {
            page: params.page ?? 1,
            per_page: 10,
            ...(params.status && { status: params.status }),
            ...(params.search && { search: params.search }),
            ...(params.group && { group: params.group }),
            ...(params.period && { period: params.period }),
          },
        }
      );
      return {
        orders: res.data?.data ?? [],
        meta: res.data?.meta ?? {
          current_page: 1,
          last_page: 1,
          per_page: 10,
          total: 0,
          from: 0,
          to: 0,
        },
      };
    },
  });
}

// --- Order Detail ---

export function useOrderDetailQuery(orderId: number | null) {
  const { getAxiosInstance } = useBaseService<OrderDetailResponse>(
    API_ENDPOINTS.ORDERS
  );

  const customerId = useAuthStore(state => state.user?.id);
  return useQuery({
    queryKey: ["order", orderId, customerId],
    enabled: !!orderId,
    queryFn: async () => {
      const res = await getAxiosInstance().get<OrderDetailResponse>(
        `${API_ENDPOINTS.ORDERS}/${orderId}`
      );
      return res.data;
    },
  });
}

export function usePaymentSummaryQuery(orderMasterId: number | null) {
  const { getAxiosInstance } = useBaseService<{ data: PaymentSummary }>(
    API_ENDPOINTS.ORDERS
  );

  return useQuery({
    queryKey: ["payment-summary", orderMasterId],
    enabled: !!orderMasterId,
    retry: false,
    refetchInterval: (query) =>
      query.state.data?.payment_status === "pending" ? 5000 : false,
    queryFn: async () => {
      const res = await getAxiosInstance().get<{ data: PaymentSummary }>(
        `${API_ENDPOINTS.ORDERS}/payment-summary/${orderMasterId}`
      );
      return res.data.data;
    },
  });
}

// --- Refund Reasons ---

export function useRefundReasonsQuery() {
  const { getAxiosInstance } = useBaseService(API_ENDPOINTS.REFUND_REASONS);

  return useQuery({
    queryKey: ["refund-reasons"],
    queryFn: async () => {
      const res = await getAxiosInstance().get<{ data: { id: number; label: string }[] }>(
        API_ENDPOINTS.REFUND_REASONS,
        { params: { per_page: 100 } }
      );
      return res.data?.data ?? [];
    },
    staleTime: 1000 * 60 * 10,
  });
}

// --- Submit Refund Request ---

export function useSubmitRefundMutation() {
  const queryClient = useQueryClient();
  const { getAxiosInstance } = useBaseService(API_ENDPOINTS.ORDER_REFUND);

  return useMutation({
    mutationFn: async (formData: FormData) => {
      const res = await getAxiosInstance().post(API_ENDPOINTS.ORDER_REFUND, formData, {
        headers: { "Content-Type": "multipart/form-data" },
      });
      return res.data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["orders"] });
      queryClient.invalidateQueries({ queryKey: ["order"] });
    },
  });
}

// --- Return Cargo ---

export function useReturnCargoQuery(orderId: number | null) {
  const { getAxiosInstance } = useBaseService(API_ENDPOINTS.RETURN_CARGO);

  return useQuery({
    queryKey: ["return-cargo", orderId],
    enabled: !!orderId,
    queryFn: async () => {
      const res = await getAxiosInstance().get<{
        success: boolean;
        data: ReturnShipment | null;
      }>(`${API_ENDPOINTS.RETURN_CARGO}/${orderId}/return-cargo`);
      return res.data?.data ?? null;
    },
  });
}

// --- Cancel Order ---

export function useCancelOrderMutation() {
  const queryClient = useQueryClient();
  const { getAxiosInstance } = useBaseService(API_ENDPOINTS.ORDER_CANCEL);

  return useMutation({
    mutationFn: async (orderId: number) => {
      const res = await getAxiosInstance().post(API_ENDPOINTS.ORDER_CANCEL, {
        order_id: orderId,
      });
      return res.data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["orders"] });
      queryClient.invalidateQueries({ queryKey: ["order"] });
    },
  });
}

export function useOrderCargoQuery(orderId: number | null) {
  const { getAxiosInstance } = useBaseService("/orders");
  return useQuery({
    queryKey: ["order-cargo", orderId],
    enabled: !!orderId,
    retry: false,
    queryFn: async () => {
      const res = await getAxiosInstance().get<{ data: (Pick<ReturnShipment, "carrier_name" | "tracking_number" | "barcode"> & { tracking_url?: string | null }) | null }>(
        `/orders/${orderId}/cargo`,
      );
      return res.data.data;
    },
  });
}

export function useOrderInvoiceQuery(orderId: number | null) {
  const { getAxiosInstance } = useBaseService(API_ENDPOINTS.ORDER_INVOICE);
  return useQuery({
    queryKey: ["order-invoice", orderId],
    enabled: !!orderId,
    retry: false,
    queryFn: async () => {
      const res = await getAxiosInstance().get<{ customer?: { name: string }; invoice_number: string; invoice_date: string | null; items: { id: number; name: string | null; quantity: number; amount: number }[]; total_amount: number }>(
        API_ENDPOINTS.ORDER_INVOICE, { params: { order_id: orderId } },
      );
      return res.data;
    },
  });
}
