import { type QueryOptions } from "@/types";

export interface SellerApplicationUser {
  id: string;
  first_name: string;
  last_name: string;
  full_name: string;
  email: string;
  phone: string;
}

export interface SellerApplicationDocumentItem {
  id: number;
  doc_type: string;
  doc_type_label: string;
  original_name: string;
  mime_type: string;
  file_size: number;
  status: "pending" | "approved" | "rejected" | string;
  review_note: string | null;
  reviewed_at: string | null;
  created_at: string | null;
}

export interface SellerApplicationEventItem {
  id: number;
  actor_type: string;
  actor_name: string | null;
  event_type: string;
  from_status: number | null;
  to_status: number | null;
  note: string | null;
  is_internal: boolean;
  meta_json: Record<string, unknown> | null;
  created_at: string | null;
}

export interface SellerApplicationMetrics {
  period_days: number;
  total_applications: number;
  by_status: Record<string, number>;
  approval_rate_pct: number;
  avg_review_hours: number | null;
  funnel: {
    submitted: number;
    approved: number;
    store_created: number;
    first_product_listed: number;
    first_sale_completed: number;
  };
}

export interface SellerApplication {
  id: string;
  tracking_code?: string | null;
  user_id: string;
  user: SellerApplicationUser;
  business_type: "individual" | "company";
  company_type?: string | null;
  seller_role?: string | null;
  company_name: string;
  brand_name: string;
  brands_summary?: string | null;
  estimated_sku_count?: string | null;
  sales_channels?: string[];
  sector: string;
  category_ids?: number[];
  allowed_category_ids?: number[];
  tax_office: string;
  tax_number: string;
  masked_tax_number?: string | null;
  mersis_number: string;
  website_url: string;
  address: {
    country: string;
    city: string;
    district: string;
    postal_code: string;
    address_line1: string;
    address_line2: string;
  };
  bank: {
    bank_name: string;
    account_holder: string;
    iban: string;
    masked_iban?: string | null;
    account_number: string;
    branch_code: string;
    swift_code: string;
  };
  note: string;
  utm?: {
    source?: string | null;
    medium?: string | null;
    campaign?: string | null;
    referral_code?: string | null;
  };
  consents?: {
    consent_at?: string | null;
    disclosure_at?: string | null;
    membership_at?: string | null;
    kvkk_at?: string | null;
    marketing_at?: string | null;
  };
  status: number;
  status_key?: string;
  status_label?: string;
  admin_note: string;
  internal_note?: string | null;
  missing_docs_list?: string[];
  iyzico_sub_merchant_key?: string | null;
  iyzico_registered_at?: string | null;
  documents?: SellerApplicationDocumentItem[];
  events?: SellerApplicationEventItem[];
  reviewed_by: string;
  reviewed_at: string;
  resubmitted_at?: string | null;
  created_at: string;
  updated_at: string;
}

export interface SellerApplicationQueryOptions extends QueryOptions {
  status?: string;
  company_type?: string;
  seller_role?: string;
  per_page?: number;
  search?: string;
  page?: number;
}
