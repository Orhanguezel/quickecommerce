import { API_ENDPOINTS } from "@/endpoints/AdminApiEndPoints";
import { useBaseService } from "@/modules/core/base.service";
import type {
  SellerApplication,
  SellerApplicationMetrics,
} from "./seller-application.type";

export const useSellerApplicationListService = () => {
  return useBaseService<SellerApplication>(
    API_ENDPOINTS.ADMIN_SELLER_APPLICATION_LIST
  );
};

export const useSellerApplicationDetailsService = () => {
  return useBaseService<SellerApplication>(
    API_ENDPOINTS.ADMIN_SELLER_APPLICATION_DETAILS
  );
};

export const useSellerApplicationMetricsService = () => {
  return useBaseService<{ status: boolean; metrics: SellerApplicationMetrics }>(
    API_ENDPOINTS.ADMIN_SELLER_APPLICATION_METRICS
  );
};

export const useSellerApplicationApproveService = () => {
  return useBaseService<Record<string, unknown>>(
    API_ENDPOINTS.ADMIN_SELLER_APPLICATION_APPROVE
  );
};

export const useSellerApplicationRejectService = () => {
  return useBaseService<Record<string, unknown>>(
    API_ENDPOINTS.ADMIN_SELLER_APPLICATION_REJECT
  );
};

export const useSellerApplicationUnderReviewService = () => {
  return useBaseService<Record<string, unknown>>(
    API_ENDPOINTS.ADMIN_SELLER_APPLICATION_UNDER_REVIEW
  );
};

export const useSellerApplicationRequestDocsService = () => {
  return useBaseService<Record<string, unknown>>(
    API_ENDPOINTS.ADMIN_SELLER_APPLICATION_REQUEST_DOCS
  );
};

export const useSellerApplicationSuspendService = () => {
  return useBaseService<Record<string, unknown>>(
    API_ENDPOINTS.ADMIN_SELLER_APPLICATION_SUSPEND
  );
};

export const useSellerApplicationInternalNoteService = () => {
  return useBaseService<Record<string, unknown>>(
    API_ENDPOINTS.ADMIN_SELLER_APPLICATION_INTERNAL_NOTE
  );
};

export const useSellerApplicationCategoriesService = () => {
  return useBaseService<Record<string, unknown>>(
    API_ENDPOINTS.ADMIN_SELLER_APPLICATION_CATEGORIES
  );
};

export const useSellerApplicationDocumentService = () => {
  return useBaseService<Record<string, unknown>>(
    API_ENDPOINTS.ADMIN_SELLER_APPLICATION_DOCUMENTS
  );
};

export const useSellerApplicationRetrySubMerchantService = () => {
  return useBaseService<Record<string, unknown>>(
    API_ENDPOINTS.ADMIN_SELLER_APPLICATION_RETRY_SUBMERCHANT
  );
};
