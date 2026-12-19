"use client";

import { Suspense, useEffect, useMemo, useState } from "react";
import { useSearchParams } from "next/navigation";
import { Link, useRouter } from "@/i18n/routing";
import { ROUTES } from "@/config/routes";
import { getApiBaseUrl } from "@/lib/api-url";
import { API_ENDPOINTS } from "@/endpoints/api-endpoints";
import {
  ArrowLeft,
  ArrowRight,
  Building2,
  Check,
  ChevronRight,
  Copy,
  CreditCard,
  Eye,
  EyeOff,
  FileCheck2,
  HelpCircle,
  Loader2,
  MessageSquare,
  RotateCcw,
  Search,
  ShieldCheck,
  Store,
  Truck,
  Upload,
  UserCheck,
} from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Checkbox } from "@/components/ui/checkbox";
import { SocialLoginButtons } from "@/components/auth/social-login-buttons";
import { useSiteInfoQuery } from "@/modules/site/site.action";
import { useThemeConfig } from "@/modules/theme/use-theme-config";
import {
  Accordion,
  AccordionContent,
  AccordionItem,
  AccordionTrigger,
} from "@/components/ui/accordion";
import { SellerApplicationTracker } from "./seller-application-tracker";

interface StepItem {
  title: string;
  subtitle: string;
  question?: string;
  answer?: string;
  image?: number;
  image_url?: string;
}

export interface BecomeSellerContent {
  login_register_section: {
    register_title: string;
    register_subtitle: string;
    login_title: string;
    login_subtitle: string;
    agree_button_title: string | null;
    social_button_enable_disable?: string | null;
    background_image: number;
    background_image_url: string;
  };
  on_board_section: {
    title: string;
    subtitle: string;
    steps: StepItem[];
  };
  video_section: {
    section_title: string;
    section_subtitle: string;
    video_url: string;
  };
  join_benefits_section: {
    title: string;
    subtitle: string;
    steps: StepItem[];
  };
  faq_section: {
    title: string;
    subtitle: string;
    steps: StepItem[];
  };
  contact_section: {
    title: string;
    subtitle: string;
    agree_button_title: string;
    image: number;
    image_url: string;
  };
}

interface BecomeSellerClientProps {
  content: BecomeSellerContent | null;
  translations: Record<string, string>;
}

interface OnboardingCategoryOption {
  id: number;
  name: string;
  slug: string;
}

interface OnboardingDocumentRequirement {
  doc_type: string;
  label: string;
  required: boolean;
  note: string;
}

interface OnboardingCompanyTypeOption {
  value: string;
  label: string;
  business_type: "individual" | "company";
  documents: OnboardingDocumentRequirement[];
}

interface OnboardingOptionsPayload {
  categories: OnboardingCategoryOption[];
  company_types: OnboardingCompanyTypeOption[];
  seller_roles: Array<{ value: string; label: string }>;
  sales_channels: Array<{ value: string; label: string }>;
  document_types: Record<string, string>;
  standards: {
    commission: string;
    payout: string;
    shipping_returns: string;
    review_process: string;
  };
}

interface SellerApplicationFormData {
  first_name: string;
  last_name: string;
  email: string;
  phone: string;
  password: string;
  password_confirmation: string;
  company_type: "sahis" | "limited" | "anonim" | "bireysel" | "diger";
  seller_role: string;
  company_name: string;
  brand_name: string;
  brands_summary: string;
  estimated_sku_count: string;
  sales_channels: string[];
  category_ids: number[];
  sector: string;
  tax_office: string;
  tax_number: string;
  mersis_number: string;
  website_url: string;
  country: string;
  city: string;
  district: string;
  postal_code: string;
  address_line1: string;
  address_line2: string;
  defer_bank_info: boolean;
  bank_name: string;
  bank_account_holder: string;
  iban: string;
  bank_account_number: string;
  bank_branch_code: string;
  swift_code: string;
  application_note: string;
  referral_code: string;
  consent_disclosure: boolean;
  consent_membership: boolean;
  consent_kvkk: boolean;
  consent_marketing: boolean;
}

const DRAFT_STORAGE_KEY = "sportoonline_seller_application_draft_v2";

const FALLBACK_DOCUMENT_TYPES: Record<string, string> = {
  vergi_levhasi: "Vergi Levhası",
  imza_sirkuleri: "İmza Sirküleri / Beyannamesi",
  ticaret_sicil: "Ticaret Sicil Gazetesi",
  faaliyet_belgesi: "Oda / Faaliyet Belgesi",
  kimlik_belgesi: "Yetkili Kimlik Fotokopisi",
  marka_yetki: "Marka Tescil / Yetkili Satıcı Belgesi",
  diger: "Diğer Destekleyici Belge",
};

const FALLBACK_CATEGORIES: OnboardingCategoryOption[] = [
  { id: 367, name: "Spor Beslenmesi", slug: "spor-beslenmesi" },
  { id: 373, name: "Fitness & Egzersiz", slug: "fitness-egzersiz" },
  { id: 378, name: "Outdoor & Kamp", slug: "outdoor-kamp" },
  { id: 384, name: "Takım & Bireysel Sporlar", slug: "takim-bireysel-sporlar" },
  { id: 393, name: "Spor Giyim & Ayakkabı", slug: "spor-giyim-ayakkabi" },
  { id: 403, name: "Çanta & Aksesuar", slug: "canta-aksesuar" },
  { id: 408, name: "Spor Kitapları", slug: "spor-kitaplari" },
];

const FALLBACK_COMPANY_TYPES: OnboardingCompanyTypeOption[] = [
  {
    value: "sahis",
    label: "Şahıs İşletmesi",
    business_type: "company",
    documents: [
      { doc_type: "vergi_levhasi", label: "Güncel Vergi Levhası", required: true, note: "GİB onaylı güncel vergi levhası." },
      { doc_type: "imza_sirkuleri", label: "İmza Beyannamesi", required: true, note: "Yetkili imza doğrulaması." },
    ],
  },
  {
    value: "limited",
    label: "Limited Şirket (Ltd. Şti.)",
    business_type: "company",
    documents: [
      { doc_type: "vergi_levhasi", label: "Güncel Vergi Levhası", required: true, note: "GİB onaylı güncel vergi levhası." },
      { doc_type: "imza_sirkuleri", label: "İmza Sirküleri", required: true, note: "Yetkili imza sirküleri." },
      { doc_type: "ticaret_sicil", label: "Ticaret Sicil Gazetesi", required: true, note: "Kuruluş veya güncel sicil kaydı." },
    ],
  },
  {
    value: "anonim",
    label: "Anonim Şirket (A.Ş.)",
    business_type: "company",
    documents: [
      { doc_type: "vergi_levhasi", label: "Güncel Vergi Levhası", required: true, note: "GİB onaylı güncel vergi levhası." },
      { doc_type: "imza_sirkuleri", label: "İmza Sirküleri", required: true, note: "Yetkili imza sirküleri." },
      { doc_type: "ticaret_sicil", label: "Ticaret Sicil Gazetesi", required: true, note: "Kuruluş veya güncel sicil kaydı." },
    ],
  },
  {
    value: "bireysel",
    label: "Bireysel Satıcı (TCKN)",
    business_type: "individual",
    documents: [
      { doc_type: "kimlik_belgesi", label: "Yetkili Kimlik Fotokopisi", required: true, note: "Yalnızca doğrulama amacıyla özel kasada saklanır." },
    ],
  },
];

const FALLBACK_ROLES = [
  { value: "uretici", label: "Üretici" },
  { value: "distributor", label: "Yetkili Distribütör" },
  { value: "marka_sahibi", label: "Marka Sahibi" },
  { value: "perakendeci", label: "Perakendeci / Bayi" },
];

const FALLBACK_CHANNELS = [
  { value: "kendi_sitesi", label: "Kendi E-Ticaret Sitesi" },
  { value: "fiziksel_magaza", label: "Fiziksel Mağaza / Depo" },
  { value: "pazaryeri", label: "Diğer Pazaryerleri" },
  { value: "toptan", label: "Toptan / B2B Dağıtım" },
];

const WIZARD_STEPS = [
  { id: 1, title: "Hesap", icon: UserCheck },
  { id: 2, title: "Firma & Vergi", icon: Building2 },
  { id: 3, title: "Kategoriler", icon: Store },
  { id: 4, title: "Belgeler", icon: FileCheck2 },
  { id: 5, title: "Banka / IBAN", icon: CreditCard },
  { id: 6, title: "Özet & Onay", icon: ShieldCheck },
] as const;

const INITIAL_FORM_DATA: SellerApplicationFormData = {
  first_name: "",
  last_name: "",
  email: "",
  phone: "",
  password: "",
  password_confirmation: "",
  company_type: "limited",
  seller_role: "perakendeci",
  company_name: "",
  brand_name: "",
  brands_summary: "",
  estimated_sku_count: "1-50",
  sales_channels: [],
  category_ids: [],
  sector: "",
  tax_office: "",
  tax_number: "",
  mersis_number: "",
  website_url: "",
  country: "Türkiye",
  city: "",
  district: "",
  postal_code: "",
  address_line1: "",
  address_line2: "",
  defer_bank_info: false,
  bank_name: "",
  bank_account_holder: "",
  iban: "",
  bank_account_number: "",
  bank_branch_code: "",
  swift_code: "",
  application_note: "",
  referral_code: "",
  consent_disclosure: false,
  consent_membership: false,
  consent_kvkk: false,
  consent_marketing: false,
};

const inputClass =
  "mt-1 h-10 border-[#cfd8e3] bg-white focus-visible:ring-2 focus-visible:ring-primary/20";
const selectClass =
  "mt-1 flex h-10 w-full rounded-md border border-[#cfd8e3] bg-white px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary/20";
const textareaClass =
  "mt-1 w-full rounded-md border border-[#cfd8e3] bg-white px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary/20";

function isBasicTurkishIbanValid(iban: string): boolean {
  const normalized = iban.replace(/\s+/g, "").toUpperCase();
  return /^TR\d{24}$/.test(normalized);
}

export function BecomeSellerClient({ content, translations: t }: BecomeSellerClientProps) {
  const router = useRouter();
  const searchParams = useSearchParams();
  const { siteInfo } = useSiteInfoQuery();
  const { loginConfig, registerConfig } = useThemeConfig();

  const initialTrackParam = searchParams.get("takip") || "";
  const [activeMode, setActiveMode] = useState<"apply" | "track">(
    initialTrackParam ? "track" : "apply"
  );
  const [currentStep, setCurrentStep] = useState<number>(1);
  const [formData, setFormData] = useState<SellerApplicationFormData>(INITIAL_FORM_DATA);
  const [draftRestored, setDraftRestored] = useState(false);
  const [queuedFiles, setQueuedFiles] = useState<Record<string, File>>({});

  const [options, setOptions] = useState<OnboardingOptionsPayload | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState("");
  const [submittedTrackingCode, setSubmittedTrackingCode] = useState<string | null>(null);
  const [submittedEmail, setSubmittedEmail] = useState<string>("");
  const [uploadReport, setUploadReport] = useState<string[]>([]);
  const [copiedCode, setCopiedCode] = useState(false);
  const [showPassword, setShowPassword] = useState(false);
  const [showConfirmPassword, setShowConfirmPassword] = useState(false);

  // Canlı kategori ve onboarding seçeneklerini çek
  useEffect(() => {
    let active = true;
    fetch(`${getApiBaseUrl()}${API_ENDPOINTS.SELLER_ONBOARDING_OPTIONS}`)
      .then((res) => (res.ok ? res.json() : null))
      .then((payload: { status?: boolean; data?: OnboardingOptionsPayload } | null) => {
        if (active && payload?.status && payload.data) {
          setOptions(payload.data);
        }
      })
      .catch(() => {
        // Fallback sabit listeler devrede kalır
      });
    return () => {
      active = false;
    };
  }, []);

  // localStorage taslağını yükle (şifre alanları asla kaydedilmez)
  useEffect(() => {
    if (typeof window === "undefined") return;
    try {
      const raw = window.localStorage.getItem(DRAFT_STORAGE_KEY);
      if (!raw) return;
      const parsed = JSON.parse(raw) as Partial<SellerApplicationFormData>;
      setFormData((prev) => ({
        ...prev,
        ...parsed,
        password: "",
        password_confirmation: "",
      }));
      setDraftRestored(true);
    } catch {
      // Bozuk taslağı sessizce yoksay
    }
  }, []);

  // Form değiştikçe taslağı otomatik kaydet (şifre hariç)
  useEffect(() => {
    if (typeof window === "undefined" || submittedTrackingCode) return;
    const { password: _p, password_confirmation: _pc, ...safeDraft } = formData;
    const hasProgress = Boolean(
      safeDraft.first_name ||
        safeDraft.email ||
        safeDraft.company_name ||
        safeDraft.tax_number ||
        safeDraft.category_ids.length > 0
    );
    if (!hasProgress) return;
    try {
      window.localStorage.setItem(DRAFT_STORAGE_KEY, JSON.stringify(safeDraft));
    } catch {
      // Depolama doluysa sessizce geç
    }
  }, [formData, submittedTrackingCode]);

  const categories = options?.categories?.length ? options.categories : FALLBACK_CATEGORIES;
  const companyTypes = options?.company_types?.length ? options.company_types : FALLBACK_COMPANY_TYPES;
  const sellerRoles = options?.seller_roles?.length ? options.seller_roles : FALLBACK_ROLES;
  const salesChannels = options?.sales_channels?.length ? options.sales_channels : FALLBACK_CHANNELS;
  const documentTypes = options?.document_types ?? FALLBACK_DOCUMENT_TYPES;

  const selectedCompanyMeta = useMemo(
    () => companyTypes.find((ct) => ct.value === formData.company_type) ?? companyTypes[0],
    [companyTypes, formData.company_type]
  );

  const updateFormField = <K extends keyof SellerApplicationFormData>(
    field: K,
    value: SellerApplicationFormData[K]
  ) => {
    setFormData((prev) => ({ ...prev, [field]: value }));
  };

  const toggleCategory = (catId: number) => {
    setFormData((prev) => {
      const exists = prev.category_ids.includes(catId);
      const nextIds = exists
        ? prev.category_ids.filter((id) => id !== catId)
        : [...prev.category_ids, catId];
      const names = categories
        .filter((cat) => nextIds.includes(cat.id))
        .map((cat) => cat.name);
      return {
        ...prev,
        category_ids: nextIds,
        sector: names.join(", "),
      };
    });
  };

  const toggleSalesChannel = (channel: string) => {
    setFormData((prev) => ({
      ...prev,
      sales_channels: prev.sales_channels.includes(channel)
        ? prev.sales_channels.filter((item) => item !== channel)
        : [...prev.sales_channels, channel],
    }));
  };

  const clearDraft = () => {
    setFormData(INITIAL_FORM_DATA);
    setQueuedFiles({});
    setCurrentStep(1);
    setDraftRestored(false);
    setError("");
    if (typeof window !== "undefined") {
      window.localStorage.removeItem(DRAFT_STORAGE_KEY);
    }
  };

  const validateStep = (step: number): string | null => {
    if (step === 1) {
      if (!formData.first_name.trim()) return "Ad alanı zorunludur.";
      if (!formData.email.trim()) return "E-posta alanı zorunludur.";
      if (formData.password.length < 8) {
        return t.password_min || "Şifre en az 8 karakter olmalıdır.";
      }
      if (formData.password !== formData.password_confirmation) {
        return t.passwords_not_match || "Şifreler eşleşmiyor.";
      }
    }

    if (step === 2) {
      if (formData.company_type !== "bireysel" && !formData.company_name.trim()) {
        return "Firma unvanı zorunludur.";
      }
      const taxDigits = formData.tax_number.replace(/\D/g, "");
      if (formData.company_type === "bireysel" && taxDigits.length !== 11) {
        return "Bireysel başvurularda 11 haneli T.C. Kimlik Numarası girilmelidir.";
      }
      if (formData.company_type === "sahis" && taxDigits.length !== 10 && taxDigits.length !== 11) {
        return "Şahıs işletmesi için 10 haneli VKN veya 11 haneli TCKN girilmelidir.";
      }
      if (
        formData.company_type !== "bireysel" &&
        formData.company_type !== "sahis" &&
        taxDigits.length !== 10
      ) {
        return "Şirket başvurularında 10 haneli Vergi Kimlik Numarası (VKN) girilmelidir.";
      }
      if (!formData.city.trim()) return "İl alanı zorunludur.";
      if (!formData.district.trim()) return "İlçe alanı zorunludur.";
      if (!formData.address_line1.trim()) return "Açık adres alanı zorunludur.";
    }

    if (step === 3) {
      if (formData.category_ids.length === 0 && !formData.sector.trim()) {
        return "Satış yapmak istediğiniz en az bir spor kategorisi seçin.";
      }
    }

    if (step === 5 && !formData.defer_bank_info) {
      if (!formData.bank_name.trim()) return "Banka adı zorunludur (veya banka bilgisini ertele seçeneğini işaretleyin).";
      if (!formData.bank_account_holder.trim()) return "Hesap sahibi adı zorunludur.";
      if (!isBasicTurkishIbanValid(formData.iban)) {
        return "Geçerli bir TR IBAN girin (TR ile başlayan 26 karakter).";
      }
    }

    if (step === 6) {
      if (!formData.consent_disclosure || !formData.consent_membership) {
        return "Devam etmek için Aydınlatma Metni ve Üye / Satıcı Sözleşmesi onayları zorunludur.";
      }
    }

    return null;
  };

  const handleNextStep = () => {
    const stepErr = validateStep(currentStep);
    if (stepErr) {
      setError(stepErr);
      return;
    }
    setError("");
    setCurrentStep((prev) => Math.min(WIZARD_STEPS.length, prev + 1));
  };

  const handlePrevStep = () => {
    setError("");
    setCurrentStep((prev) => Math.max(1, prev - 1));
  };

  const handleQueueFile = (docType: string, file: File | null) => {
    if (!file) {
      setQueuedFiles((prev) => {
        const next = { ...prev };
        delete next[docType];
        return next;
      });
      return;
    }
    if (file.size > 5 * 1024 * 1024) {
      setError("Belge boyutu en fazla 5 MB olabilir.");
      return;
    }
    setError("");
    setQueuedFiles((prev) => ({ ...prev, [docType]: file }));
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    for (const stepNum of [1, 2, 3, 5, 6]) {
      const stepErr = validateStep(stepNum);
      if (stepErr) {
        setCurrentStep(stepNum);
        setError(stepErr);
        return;
      }
    }

    setError("");
    setLoading(true);
    setUploadReport([]);

    const derivedBusinessType =
      formData.company_type === "bireysel" ? "individual" : "company";
    const resolvedSector =
      formData.sector.trim() ||
      categories
        .filter((cat) => formData.category_ids.includes(cat.id))
        .map((cat) => cat.name)
        .join(", ") ||
      "Spor & Outdoor";

    try {
      const applicationDetails = {
        company_name: formData.company_name,
        brand_name: formData.brand_name,
        sector: resolvedSector,
        tax_office: formData.tax_office,
        tax_number: formData.tax_number,
        mersis_number: formData.mersis_number,
        website_url: formData.website_url || undefined,
        address: {
          country: formData.country,
          city: formData.city,
          district: formData.district,
          postal_code: formData.postal_code,
          address_line1: formData.address_line1,
          address_line2: formData.address_line2,
        },
        bank: formData.defer_bank_info
          ? {}
          : {
              bank_name: formData.bank_name,
              account_holder: formData.bank_account_holder,
              iban: formData.iban,
              account_number: formData.bank_account_number,
              branch_code: formData.bank_branch_code,
              swift_code: formData.swift_code,
            },
        note: formData.application_note,
      };

      const res = await fetch(`${getApiBaseUrl()}${API_ENDPOINTS.SELLER_REGISTER}`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          first_name: formData.first_name,
          last_name: formData.last_name,
          email: formData.email,
          phone: formData.phone,
          password: formData.password,
          password_confirmation: formData.password_confirmation,
          business_type: derivedBusinessType,
          company_type: formData.company_type,
          seller_role: formData.seller_role,
          category_ids: formData.category_ids,
          brands_summary: formData.brands_summary,
          estimated_sku_count: formData.estimated_sku_count,
          sales_channels: formData.sales_channels,
          defer_bank_info: formData.defer_bank_info,
          utm_source: searchParams.get("utm_source") || undefined,
          utm_medium: searchParams.get("utm_medium") || undefined,
          utm_campaign: searchParams.get("utm_campaign") || undefined,
          referral_code: formData.referral_code || searchParams.get("ref") || undefined,
          consent_disclosure: formData.consent_disclosure,
          consent_membership: formData.consent_membership,
          consent_kvkk: formData.consent_kvkk,
          consent_marketing: formData.consent_marketing,
          ...applicationDetails,
          application_details: applicationDetails,
        }),
      });

      const data = (await res.json()) as {
        status?: boolean;
        message?: string;
        tracking_code?: string;
        errors?: Record<string, string[]>;
      };

      if (!res.ok || !data.status) {
        if (data.errors) {
          const firstError = Object.values(data.errors).flat()[0];
          setError(String(firstError));
        } else if (data.message) {
          setError(data.message);
        } else if (typeof data === "object" && !Array.isArray(data)) {
          const firstError = Object.values(data).flat()[0];
          setError(String(firstError));
        } else {
          setError(t.registration_failed || "Kayıt başarısız oldu");
        }
        return;
      }

      const code = data.tracking_code || "";
      const applicantEmail = formData.email.trim();
      setSubmittedTrackingCode(code || "ALINDI");
      setSubmittedEmail(applicantEmail);

      // Seçili belgeleri özel kasaya güvenli olarak yükle
      const queuedEntries = Object.entries(queuedFiles);
      if (code && queuedEntries.length > 0) {
        const results: string[] = [];
        for (const [docType, file] of queuedEntries) {
          try {
            const fd = new FormData();
            fd.append("tracking_code", code);
            fd.append("email", applicantEmail);
            fd.append("doc_type", docType);
            fd.append("file", file);
            const upRes = await fetch(
              `${getApiBaseUrl()}${API_ENDPOINTS.SELLER_ONBOARDING_DOCUMENTS}`,
              { method: "POST", body: fd }
            );
            const label = documentTypes[docType] || docType;
            results.push(
              upRes.ok
                ? `${label}: Yüklendi`
                : `${label}: Yüklenemedi (takip ekranından tekrar yükleyebilirsiniz)`
            );
          } catch {
            results.push(`${documentTypes[docType] || docType}: Bağlantı hatası`);
          }
        }
        setUploadReport(results);
      }

      if (typeof window !== "undefined") {
        window.localStorage.removeItem(DRAFT_STORAGE_KEY);
      }
    } catch {
      setError(t.generic_error || "Bir hata oluştu. Lütfen tekrar deneyin.");
    } finally {
      setLoading(false);
    }
  };

  const handleCopyCode = () => {
    if (!submittedTrackingCode || typeof navigator === "undefined") return;
    navigator.clipboard?.writeText(submittedTrackingCode).catch(() => {});
    setCopiedCode(true);
    setTimeout(() => setCopiedCode(false), 2000);
  };

  const login_register_section = content?.login_register_section;
  const on_board_section = content?.on_board_section;
  const faq_section = content?.faq_section;
  const contact_section = content?.contact_section;

  const sideImageUrl =
    login_register_section?.background_image_url ||
    registerConfig.imageUrl ||
    loginConfig.imageUrl ||
    "/images/reg_bg.png";

  const showGoogle = siteInfo?.com_google_login_enabled === "on";
  const showFacebook = siteInfo?.com_facebook_login_enabled === "on";
  const showSocialButtons =
    (showGoogle || showFacebook) &&
    login_register_section?.social_button_enable_disable !== "off";

  const standards = options?.standards ?? {
    commission:
      "Komisyon oranları ürün kategorisine göre belirlenir ve mağaza aktivasyonu öncesinde satıcı sözleşmesinde açıkça paylaşılır.",
    payout:
      "Ödemeler iyzico Pazaryeri alt üye işyeri altyapısı üzerinden tahsil edilir; teslimat ve yasal onay süreci sonrası tanımlı IBAN hesabınıza aktarılır.",
    shipping_returns:
      "Satıcılar kargolama termin süresine, faturalı ve orijinal ürün gönderimine ve 6502 sayılı kanun kapsamındaki iade süreçlerine uymakla yükümlüdür.",
    review_process:
      "Başvurular operasyon ekibi tarafından belge ve kategori uygunluğu açısından incelenir; eksik belge varsa takip ekranı üzerinden tamamlanabilir.",
  };

  return (
    <div className="min-h-screen bg-[#f4f6fb]">
      <div className="border-b bg-white/80 backdrop-blur-sm">
        <div className="container py-3">
          <nav className="flex items-center gap-1.5 text-sm text-muted-foreground">
            <Link href={ROUTES.HOME} className="hover:text-foreground">
              {t.home}
            </Link>
            <ChevronRight className="h-3.5 w-3.5" />
            <span className="text-foreground">{t.become_seller}</span>
          </nav>
        </div>
      </div>

      <section className="py-8 lg:py-12">
        <div className="container">
          <div className="mx-auto grid max-w-7xl items-start gap-8 lg:grid-cols-[minmax(0,420px)_minmax(0,1fr)]">
            {/* Sol bilgi sütunu */}
            <div className="space-y-5">
              <div className="rounded-xl border border-[#dbe3f0] bg-white p-5 shadow-sm">
                <span className="inline-flex items-center gap-1.5 rounded-full bg-primary/10 px-3 py-1 text-xs font-semibold text-primary">
                  <Store className="h-3.5 w-3.5" />
                  SportoOnline Satıcı Başvuru Merkezi
                </span>
                <h1 className="mt-3 text-2xl font-bold leading-tight text-foreground lg:text-3xl">
                  {login_register_section?.register_title || "SportoOnline'da Mağazanızı Açın"}
                </h1>
                <p className="mt-2 text-sm text-muted-foreground">
                  Spor beslenmesi, fitness, outdoor, spor giyim ve ekipman kategorilerinde
                  orijinal ürünlerinizi güvenli ödeme altyapısıyla Türkiye geneline ulaştırın.
                </p>

                <div className="mt-5 space-y-3 border-t pt-4 text-xs">
                  <div className="flex items-start gap-2.5">
                    <ShieldCheck className="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                    <div>
                      <p className="font-semibold text-foreground">Şeffaf Komisyon &amp; Sözleşme</p>
                      <p className="text-muted-foreground">{standards.commission}</p>
                    </div>
                  </div>
                  <div className="flex items-start gap-2.5">
                    <CreditCard className="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                    <div>
                      <p className="font-semibold text-foreground">iyzico Pazaryeri Hakediş Altyapısı</p>
                      <p className="text-muted-foreground">{standards.payout}</p>
                    </div>
                  </div>
                  <div className="flex items-start gap-2.5">
                    <Truck className="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                    <div>
                      <p className="font-semibold text-foreground">Kargo &amp; İade Standartları</p>
                      <p className="text-muted-foreground">{standards.shipping_returns}</p>
                    </div>
                  </div>
                </div>
              </div>

              <div className="hidden overflow-hidden rounded-xl border border-[#dbe3f0] bg-white p-3 lg:block">
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img
                  src={sideImageUrl}
                  alt="SportoOnline Satıcı Başvuru"
                  className="h-auto w-full rounded-lg object-contain"
                />
              </div>
            </div>

            {/* Sağ başvuru / takip kartı */}
            <div className="rounded-xl border border-[#d5dbe7] bg-white p-5 shadow-sm md:p-7">
              <div className="mb-6 flex flex-wrap items-center justify-between gap-3 border-b pb-4">
                <div className="inline-flex rounded-lg bg-muted p-1">
                  <button
                    type="button"
                    onClick={() => setActiveMode("apply")}
                    className={`rounded-md px-4 py-2 text-xs font-semibold transition-colors sm:text-sm ${
                      activeMode === "apply"
                        ? "bg-white text-foreground shadow-sm"
                        : "text-muted-foreground hover:text-foreground"
                    }`}
                  >
                    Yeni Satıcı Başvurusu
                  </button>
                  <button
                    type="button"
                    onClick={() => setActiveMode("track")}
                    className={`flex items-center gap-1.5 rounded-md px-4 py-2 text-xs font-semibold transition-colors sm:text-sm ${
                      activeMode === "track"
                        ? "bg-white text-foreground shadow-sm"
                        : "text-muted-foreground hover:text-foreground"
                    }`}
                  >
                    <Search className="h-3.5 w-3.5" />
                    Başvuru Takip &amp; Belge
                  </button>
                </div>

                {activeMode === "apply" && draftRestored && !submittedTrackingCode && (
                  <button
                    type="button"
                    onClick={clearDraft}
                    className="inline-flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                  >
                    <RotateCcw className="h-3.5 w-3.5" />
                    Taslağı Temizle
                  </button>
                )}
              </div>

              {activeMode === "track" ? (
                <SellerApplicationTracker
                  initialTrackingCode={submittedTrackingCode || initialTrackParam}
                  initialEmail={submittedEmail || formData.email}
                  documentTypes={documentTypes}
                />
              ) : submittedTrackingCode ? (
                <div className="space-y-5 py-6 text-center">
                  <div className="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-emerald-100">
                    <Check className="h-8 w-8 text-emerald-600" />
                  </div>
                  <div>
                    <h2 className="text-xl font-bold text-foreground">
                      {t.registration_success_title || "Başvurunuz Alındı"}
                    </h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                      Operasyon ekibimiz başvurunuzu inceleyip e-posta ile bilgilendirecektir.
                      Aşağıdaki takip kodunu saklayın.
                    </p>
                  </div>

                  <div className="mx-auto flex max-w-md items-center justify-between rounded-lg border bg-muted/40 px-4 py-3">
                    <div className="text-left">
                      <p className="text-[11px] uppercase tracking-wide text-muted-foreground">
                        Başvuru Takip Kodu
                      </p>
                      <p className="font-mono text-lg font-bold text-foreground">
                        {submittedTrackingCode}
                      </p>
                    </div>
                    <Button type="button" variant="outline" size="sm" onClick={handleCopyCode}>
                      <Copy className="mr-1.5 h-3.5 w-3.5" />
                      {copiedCode ? "Kopyalandı" : "Kopyala"}
                    </Button>
                  </div>

                  {uploadReport.length > 0 && (
                    <div className="mx-auto max-w-md rounded-lg border bg-white p-3 text-left text-xs">
                      <p className="mb-1.5 font-semibold text-foreground">Belge Yükleme Özeti</p>
                      <ul className="space-y-1 text-muted-foreground">
                        {uploadReport.map((line) => (
                          <li key={line}>• {line}</li>
                        ))}
                      </ul>
                    </div>
                  )}

                  <div className="flex flex-wrap justify-center gap-3 pt-2">
                    <Button type="button" onClick={() => setActiveMode("track")}>
                      <Search className="mr-2 h-4 w-4" />
                      Başvurumu Takip Et / Belge Yükle
                    </Button>
                    <Button type="button" variant="outline" onClick={() => router.push(ROUTES.HOME)}>
                      {t.home}
                    </Button>
                  </div>
                </div>
              ) : (
                <>
                  {/* 6 Adımlı İlerleme Çubuğu */}
                  <div className="mb-6">
                    <div className="grid grid-cols-3 gap-2 sm:grid-cols-6">
                      {WIZARD_STEPS.map((step) => {
                        const StepIcon = step.icon;
                        const isDone = currentStep > step.id;
                        const isActive = currentStep === step.id;
                        return (
                          <button
                            key={step.id}
                            type="button"
                            onClick={() => {
                              if (step.id < currentStep) {
                                setError("");
                                setCurrentStep(step.id);
                              }
                            }}
                            className={`flex flex-col items-center gap-1 rounded-lg border px-2 py-2 text-center transition-colors ${
                              isActive
                                ? "border-primary bg-primary/5 text-primary"
                                : isDone
                                  ? "border-emerald-200 bg-emerald-50/60 text-emerald-700"
                                  : "border-[#e6ebf3] text-muted-foreground"
                            }`}
                          >
                            <StepIcon className="h-4 w-4" />
                            <span className="text-[11px] font-medium leading-tight">
                              {step.id}. {step.title}
                            </span>
                          </button>
                        );
                      })}
                    </div>
                    {draftRestored && (
                      <p className="mt-2 text-[11px] text-muted-foreground">
                        Kaydedilmiş başvuru taslağınız geri yüklendi (şifre güvenliğiniz için taslakta saklanmaz).
                      </p>
                    )}
                  </div>

                  <form onSubmit={handleSubmit} className="space-y-5">
                    {/* ADIM 1: Hesap & Yetkili */}
                    {currentStep === 1 && (
                      <div className="space-y-4">
                        <h2 className="text-base font-semibold text-foreground">
                          1. Yetkili Hesap Bilgileri
                        </h2>
                        <div className="grid gap-4 sm:grid-cols-2">
                          <div>
                            <Label htmlFor="first_name">{t.first_name} *</Label>
                            <Input
                              id="first_name"
                              value={formData.first_name}
                              onChange={(e) => updateFormField("first_name", e.target.value)}
                              className={inputClass}
                              required
                            />
                          </div>
                          <div>
                            <Label htmlFor="last_name">{t.last_name}</Label>
                            <Input
                              id="last_name"
                              value={formData.last_name}
                              onChange={(e) => updateFormField("last_name", e.target.value)}
                              className={inputClass}
                            />
                          </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                          <div>
                            <Label htmlFor="email">{t.email} *</Label>
                            <Input
                              id="email"
                              type="email"
                              value={formData.email}
                              onChange={(e) => updateFormField("email", e.target.value)}
                              className={inputClass}
                              required
                            />
                          </div>
                          <div>
                            <Label htmlFor="phone">{t.phone}</Label>
                            <Input
                              id="phone"
                              type="tel"
                              value={formData.phone}
                              onChange={(e) => updateFormField("phone", e.target.value)}
                              placeholder="05XX XXX XX XX"
                              className={inputClass}
                            />
                          </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                          <div>
                            <Label htmlFor="password">{t.password} *</Label>
                            <div className="relative mt-1">
                              <Input
                                id="password"
                                type={showPassword ? "text" : "password"}
                                value={formData.password}
                                onChange={(e) => updateFormField("password", e.target.value)}
                                className={`${inputClass} mt-0 pr-10`}
                                required
                              />
                              <button
                                type="button"
                                onClick={() => setShowPassword(!showPassword)}
                                className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                              >
                                {showPassword ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                              </button>
                            </div>
                          </div>
                          <div>
                            <Label htmlFor="password_confirmation">{t.confirm_password} *</Label>
                            <div className="relative mt-1">
                              <Input
                                id="password_confirmation"
                                type={showConfirmPassword ? "text" : "password"}
                                value={formData.password_confirmation}
                                onChange={(e) => updateFormField("password_confirmation", e.target.value)}
                                className={`${inputClass} mt-0 pr-10`}
                                required
                              />
                              <button
                                type="button"
                                onClick={() => setShowConfirmPassword(!showConfirmPassword)}
                                className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                              >
                                {showConfirmPassword ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                              </button>
                            </div>
                          </div>
                        </div>
                      </div>
                    )}

                    {/* ADIM 2: Firma, Vergi ve Adres */}
                    {currentStep === 2 && (
                      <div className="space-y-4">
                        <h2 className="text-base font-semibold text-foreground">
                          2. Firma, Vergi ve Adres Bilgileri
                        </h2>

                        <div className="grid gap-4 sm:grid-cols-2">
                          <div>
                            <Label htmlFor="company_type">İşletme Türü *</Label>
                            <select
                              id="company_type"
                              value={formData.company_type}
                              onChange={(e) =>
                                updateFormField(
                                  "company_type",
                                  e.target.value as SellerApplicationFormData["company_type"]
                                )
                              }
                              className={selectClass}
                            >
                              {companyTypes.map((ct) => (
                                <option key={ct.value} value={ct.value}>
                                  {ct.label}
                                </option>
                              ))}
                            </select>
                          </div>
                          <div>
                            <Label htmlFor="seller_role">Satıcı Rolü *</Label>
                            <select
                              id="seller_role"
                              value={formData.seller_role}
                              onChange={(e) => updateFormField("seller_role", e.target.value)}
                              className={selectClass}
                            >
                              {sellerRoles.map((role) => (
                                <option key={role.value} value={role.value}>
                                  {role.label}
                                </option>
                              ))}
                            </select>
                          </div>
                        </div>

                        {formData.company_type !== "bireysel" && (
                          <div>
                            <Label htmlFor="company_name">Resmi Firma Unvanı *</Label>
                            <Input
                              id="company_name"
                              value={formData.company_name}
                              onChange={(e) => updateFormField("company_name", e.target.value)}
                              className={inputClass}
                              required
                            />
                          </div>
                        )}

                        <div className="grid gap-4 sm:grid-cols-2">
                          <div>
                            <Label htmlFor="tax_number">
                              {formData.company_type === "bireysel"
                                ? "T.C. Kimlik Numarası (11 Hane) *"
                                : formData.company_type === "sahis"
                                  ? "VKN (10 Hane) veya TCKN (11 Hane) *"
                                  : "Vergi Kimlik Numarası (10 Hane) *"}
                            </Label>
                            <Input
                              id="tax_number"
                              inputMode="numeric"
                              maxLength={11}
                              value={formData.tax_number}
                              onChange={(e) =>
                                updateFormField("tax_number", e.target.value.replace(/\D/g, "").slice(0, 11))
                              }
                              className={inputClass}
                              required
                            />
                          </div>
                          <div>
                            <Label htmlFor="tax_office">Vergi Dairesi</Label>
                            <Input
                              id="tax_office"
                              value={formData.tax_office}
                              onChange={(e) => updateFormField("tax_office", e.target.value)}
                              className={inputClass}
                            />
                          </div>
                        </div>

                        {formData.company_type !== "bireysel" && (
                          <div>
                            <Label htmlFor="mersis_number">MERSİS Numarası (İsteğe Bağlı)</Label>
                            <Input
                              id="mersis_number"
                              value={formData.mersis_number}
                              onChange={(e) => updateFormField("mersis_number", e.target.value)}
                              className={inputClass}
                            />
                          </div>
                        )}

                        <div className="grid gap-4 sm:grid-cols-3">
                          <div>
                            <Label htmlFor="city">İl *</Label>
                            <Input
                              id="city"
                              value={formData.city}
                              onChange={(e) => updateFormField("city", e.target.value)}
                              className={inputClass}
                              required
                            />
                          </div>
                          <div>
                            <Label htmlFor="district">İlçe *</Label>
                            <Input
                              id="district"
                              value={formData.district}
                              onChange={(e) => updateFormField("district", e.target.value)}
                              className={inputClass}
                              required
                            />
                          </div>
                          <div>
                            <Label htmlFor="postal_code">Posta Kodu</Label>
                            <Input
                              id="postal_code"
                              value={formData.postal_code}
                              onChange={(e) => updateFormField("postal_code", e.target.value)}
                              className={inputClass}
                            />
                          </div>
                        </div>

                        <div>
                          <Label htmlFor="address_line1">Açık Adres *</Label>
                          <textarea
                            id="address_line1"
                            rows={2}
                            value={formData.address_line1}
                            onChange={(e) => updateFormField("address_line1", e.target.value)}
                            className={textareaClass}
                            required
                          />
                        </div>
                      </div>
                    )}

                    {/* ADIM 3: Mağaza & Spor Kategorileri */}
                    {currentStep === 3 && (
                      <div className="space-y-4">
                        <h2 className="text-base font-semibold text-foreground">
                          3. Mağaza Profili ve Satış Kategorileri
                        </h2>

                        <div className="grid gap-4 sm:grid-cols-2">
                          <div>
                            <Label htmlFor="brand_name">Mağaza / Marka Adı</Label>
                            <Input
                              id="brand_name"
                              value={formData.brand_name}
                              onChange={(e) => updateFormField("brand_name", e.target.value)}
                              placeholder="SportoOnline'da görünecek mağaza adı"
                              className={inputClass}
                            />
                          </div>
                          <div>
                            <Label htmlFor="estimated_sku_count">Tahmini Ürün (SKU) Sayısı</Label>
                            <select
                              id="estimated_sku_count"
                              value={formData.estimated_sku_count}
                              onChange={(e) => updateFormField("estimated_sku_count", e.target.value)}
                              className={selectClass}
                            >
                              <option value="1-50">1 – 50 ürün</option>
                              <option value="51-250">51 – 250 ürün</option>
                              <option value="251-1000">251 – 1.000 ürün</option>
                              <option value="1000+">1.000+ ürün</option>
                            </select>
                          </div>
                        </div>

                        <div>
                          <Label className="mb-2 block">
                            Satış Yapmak İstediğiniz SportoOnline Kategorileri *
                          </Label>
                          <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            {categories.map((cat) => {
                              const selected = formData.category_ids.includes(cat.id);
                              return (
                                <button
                                  key={cat.id}
                                  type="button"
                                  onClick={() => toggleCategory(cat.id)}
                                  className={`flex items-center justify-between rounded-lg border px-3 py-2 text-left text-xs font-medium transition-colors ${
                                    selected
                                      ? "border-primary bg-primary/10 text-primary"
                                      : "border-[#dbe3f0] bg-white text-foreground hover:border-primary/40"
                                  }`}
                                >
                                  <span>{cat.name}</span>
                                  {selected && <Check className="h-3.5 w-3.5 shrink-0" />}
                                </button>
                              );
                            })}
                          </div>
                        </div>

                        <div>
                          <Label htmlFor="brands_summary">
                            Satışını Yapacağınız Başlıca Markalar (İsteğe Bağlı)
                          </Label>
                          <Input
                            id="brands_summary"
                            value={formData.brands_summary}
                            onChange={(e) => updateFormField("brands_summary", e.target.value)}
                            placeholder="Örn: Kendi markamız, Nike, Adidas, Optimum Nutrition..."
                            className={inputClass}
                          />
                        </div>

                        <div>
                          <Label className="mb-2 block">Mevcut Satış Kanallarınız</Label>
                          <div className="flex flex-wrap gap-2">
                            {salesChannels.map((ch) => {
                              const active = formData.sales_channels.includes(ch.value);
                              return (
                                <button
                                  key={ch.value}
                                  type="button"
                                  onClick={() => toggleSalesChannel(ch.value)}
                                  className={`rounded-full border px-3 py-1 text-xs font-medium transition-colors ${
                                    active
                                      ? "border-primary bg-primary text-white"
                                      : "border-[#cfd8e3] bg-white text-muted-foreground hover:text-foreground"
                                  }`}
                                >
                                  {ch.label}
                                </button>
                              );
                            })}
                          </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                          <div>
                            <Label htmlFor="website_url">Web Sitesi (İsteğe Bağlı)</Label>
                            <Input
                              id="website_url"
                              type="url"
                              value={formData.website_url}
                              onChange={(e) => updateFormField("website_url", e.target.value)}
                              placeholder="https://..."
                              className={inputClass}
                            />
                          </div>
                          <div>
                            <Label htmlFor="referral_code">Davet / Referans Kodu (İsteğe Bağlı)</Label>
                            <Input
                              id="referral_code"
                              value={formData.referral_code}
                              onChange={(e) => updateFormField("referral_code", e.target.value)}
                              className={inputClass}
                            />
                          </div>
                        </div>
                      </div>
                    )}

                    {/* ADIM 4: Belgeler */}
                    {currentStep === 4 && (
                      <div className="space-y-4">
                        <div>
                          <h2 className="text-base font-semibold text-foreground">
                            4. Şirket &amp; Yetki Belgeleri (Güvenli Özel Kasa)
                          </h2>
                          <p className="mt-1 text-xs text-muted-foreground">
                            Belgeleriniz herkese açık olmayan özel sunucu kasasında saklanır ve
                            yalnızca yetkili operasyon ekibi tarafından görüntülenir. Hazır
                            olmayan belgeleri başvuru sonrasında takip kodunuzla tamamlayabilirsiniz.
                          </p>
                        </div>

                        <div className="space-y-3">
                          {(selectedCompanyMeta?.documents ?? []).map((docReq) => {
                            const selectedFile = queuedFiles[docReq.doc_type];
                            return (
                              <div
                                key={docReq.doc_type}
                                className="rounded-lg border border-[#e6ebf3] bg-[#fafbfd] p-3.5"
                              >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                  <div>
                                    <p className="text-sm font-medium text-foreground">
                                      {docReq.label}
                                      {docReq.required ? (
                                        <span className="ml-1.5 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800">
                                          Onay için gerekli
                                        </span>
                                      ) : (
                                        <span className="ml-1.5 text-[11px] text-muted-foreground">
                                          (İsteğe bağlı)
                                        </span>
                                      )}
                                    </p>
                                    <p className="text-xs text-muted-foreground">{docReq.note}</p>
                                  </div>
                                  <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-md border bg-white px-3 py-1.5 text-xs font-medium hover:bg-muted">
                                    <Upload className="h-3.5 w-3.5" />
                                    {selectedFile ? "Değiştir" : "Dosya Seç"}
                                    <input
                                      type="file"
                                      accept=".pdf,.jpg,.jpeg,.png"
                                      className="hidden"
                                      onChange={(event) =>
                                        handleQueueFile(
                                          docReq.doc_type,
                                          event.target.files?.[0] ?? null
                                        )
                                      }
                                    />
                                  </label>
                                </div>
                                {selectedFile && (
                                  <div className="mt-2 flex items-center justify-between rounded bg-emerald-50 px-2.5 py-1.5 text-xs text-emerald-800">
                                    <span className="truncate">{selectedFile.name}</span>
                                    <button
                                      type="button"
                                      onClick={() => handleQueueFile(docReq.doc_type, null)}
                                      className="ml-2 font-semibold underline"
                                    >
                                      Kaldır
                                    </button>
                                  </div>
                                )}
                              </div>
                            );
                          })}
                        </div>
                      </div>
                    )}

                    {/* ADIM 5: Banka & IBAN */}
                    {currentStep === 5 && (
                      <div className="space-y-4">
                        <div>
                          <h2 className="text-base font-semibold text-foreground">
                            5. Banka ve Hakediş Bilgileri (iyzico Alt Üye İşyeri)
                          </h2>
                          <p className="mt-1 text-xs text-muted-foreground">
                            Ödeme hakedişleriniz yalnızca firma/yetkili adına tanımlı TR IBAN
                            hesabına aktarılır. İsterseniz bu aşamayı atlayıp banka bilgilerinizi
                            onay öncesinde tamamlayabilirsiniz.
                          </p>
                        </div>

                        <div className="flex items-start gap-2 rounded-lg border border-blue-200 bg-blue-50/60 p-3">
                          <Checkbox
                            id="defer_bank_info"
                            checked={formData.defer_bank_info}
                            onCheckedChange={(checked) =>
                              updateFormField("defer_bank_info", Boolean(checked))
                            }
                          />
                          <label htmlFor="defer_bank_info" className="cursor-pointer text-xs leading-relaxed text-foreground">
                            <span className="font-semibold">
                              Banka / IBAN bilgilerimi ön inceleme sonrasında paylaşmak istiyorum
                            </span>{" "}
                            (Hassas finansal veriyi ilk başvuruda göndermeden başvurunuzu iletebilirsiniz;
                            mağaza aktivasyonu öncesi tamamlanması gerekir).
                          </label>
                        </div>

                        {!formData.defer_bank_info && (
                          <div className="space-y-4">
                            <div className="grid gap-4 sm:grid-cols-2">
                              <div>
                                <Label htmlFor="bank_name">Banka Adı *</Label>
                                <Input
                                  id="bank_name"
                                  value={formData.bank_name}
                                  onChange={(e) => updateFormField("bank_name", e.target.value)}
                                  className={inputClass}
                                />
                              </div>
                              <div>
                                <Label htmlFor="bank_account_holder">Hesap Sahibi *</Label>
                                <Input
                                  id="bank_account_holder"
                                  value={formData.bank_account_holder}
                                  onChange={(e) =>
                                    updateFormField("bank_account_holder", e.target.value)
                                  }
                                  className={inputClass}
                                />
                              </div>
                            </div>

                            <div>
                              <Label htmlFor="iban">TR IBAN (26 Karakter) *</Label>
                              <Input
                                id="iban"
                                value={formData.iban}
                                onChange={(e) =>
                                  updateFormField(
                                    "iban",
                                    e.target.value.toUpperCase().replace(/[^A-Z0-9 ]/g, "")
                                  )
                                }
                                placeholder="TR00 0000 0000 0000 0000 0000 00"
                                className={`${inputClass} font-mono`}
                              />
                            </div>
                          </div>
                        )}

                        <div>
                          <Label htmlFor="application_note">Operasyon Ekibine Ek Not (İsteğe Bağlı)</Label>
                          <textarea
                            id="application_note"
                            rows={2}
                            value={formData.application_note}
                            onChange={(e) => updateFormField("application_note", e.target.value)}
                            className={textareaClass}
                            placeholder="Örn: Depo lokasyonu, XML/ERP entegrasyon talebi, marka yetki bilgisi..."
                          />
                        </div>
                      </div>
                    )}

                    {/* ADIM 6: Özet & Ayrıştırılmış KVKK Onayları */}
                    {currentStep === 6 && (
                      <div className="space-y-4">
                        <h2 className="text-base font-semibold text-foreground">
                          6. Başvuru Özeti ve Yasal Onaylar
                        </h2>

                        <div className="grid gap-2 rounded-lg border bg-[#fafbfd] p-4 text-xs sm:grid-cols-2">
                          <div>
                            <span className="text-muted-foreground">Yetkili: </span>
                            <span className="font-medium">
                              {formData.first_name} {formData.last_name} ({formData.email})
                            </span>
                          </div>
                          <div>
                            <span className="text-muted-foreground">Firma / Tip: </span>
                            <span className="font-medium">
                              {formData.company_name || "Bireysel"} · {selectedCompanyMeta?.label}
                            </span>
                          </div>
                          <div>
                            <span className="text-muted-foreground">Kategoriler: </span>
                            <span className="font-medium">{formData.sector || "-"}</span>
                          </div>
                          <div>
                            <span className="text-muted-foreground">Belgeler &amp; IBAN: </span>
                            <span className="font-medium">
                              {Object.keys(queuedFiles).length} belge ·{" "}
                              {formData.defer_bank_info ? "IBAN sonra tamamlanacak" : "IBAN girildi"}
                            </span>
                          </div>
                        </div>

                        <div className="space-y-3 rounded-lg border p-4">
                          <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                            Zorunlu Sözleşme &amp; Bilgilendirme
                          </p>
                          <div className="flex items-start gap-2">
                            <Checkbox
                              id="consent_disclosure"
                              checked={formData.consent_disclosure}
                              onCheckedChange={(checked) =>
                                updateFormField("consent_disclosure", Boolean(checked))
                              }
                            />
                            <label htmlFor="consent_disclosure" className="cursor-pointer text-xs leading-relaxed">
                              <a
                                href="/aydinlatma-metni"
                                target="_blank"
                                rel="noopener noreferrer"
                                className="font-medium text-primary underline underline-offset-2"
                              >
                                KVKK Aydınlatma Metni
                              </a>
                              &lsquo;ni okudum ve anladım. *
                            </label>
                          </div>

                          <div className="flex items-start gap-2">
                            <Checkbox
                              id="consent_membership"
                              checked={formData.consent_membership}
                              onCheckedChange={(checked) =>
                                updateFormField("consent_membership", Boolean(checked))
                              }
                            />
                            <label htmlFor="consent_membership" className="cursor-pointer text-xs leading-relaxed">
                              <a
                                href="/uye-sozlesmesi"
                                target="_blank"
                                rel="noopener noreferrer"
                                className="font-medium text-primary underline underline-offset-2"
                              >
                                Üye ve Satıcı Ön Başvuru Sözleşmesi
                              </a>
                              &lsquo;ni okudum, kabul ediyorum. *
                            </label>
                          </div>

                          <div className="border-t pt-3">
                            <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                              İsteğe Bağlı Açık Rıza &amp; İletişim Tercihleri
                            </p>
                            <div className="space-y-2.5">
                              <div className="flex items-start gap-2">
                                <Checkbox
                                  id="consent_kvkk"
                                  checked={formData.consent_kvkk}
                                  onCheckedChange={(checked) =>
                                    updateFormField("consent_kvkk", Boolean(checked))
                                  }
                                />
                                <label htmlFor="consent_kvkk" className="cursor-pointer text-xs leading-relaxed text-muted-foreground">
                                  <a
                                    href="/kvkk-acik-riza"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="text-primary underline underline-offset-2"
                                  >
                                    KVKK Açık Rıza Beyanı
                                  </a>{" "}
                                  kapsamında ek doğrulama/pazarlama analizleri için açık rıza veriyorum (isteğe bağlı).
                                </label>
                              </div>
                              <div className="flex items-start gap-2">
                                <Checkbox
                                  id="consent_marketing"
                                  checked={formData.consent_marketing}
                                  onCheckedChange={(checked) =>
                                    updateFormField("consent_marketing", Boolean(checked))
                                  }
                                />
                                <label htmlFor="consent_marketing" className="cursor-pointer text-xs leading-relaxed text-muted-foreground">
                                  Satıcı kampanya ve büyüme bilgilendirme iletileri almak istiyorum (isteğe bağlı).
                                </label>
                              </div>
                            </div>
                          </div>
                        </div>
                      </div>
                    )}

                    {error && (
                      <p className="rounded-md bg-destructive/10 p-3 text-xs font-medium text-destructive">
                        {error}
                      </p>
                    )}

                    <div className="flex items-center justify-between gap-3 border-t pt-4">
                      {currentStep > 1 ? (
                        <Button type="button" variant="outline" onClick={handlePrevStep}>
                          <ArrowLeft className="mr-1.5 h-4 w-4" />
                          Önceki Adım
                        </Button>
                      ) : (
                        <span className="text-xs text-muted-foreground">
                          Adım {currentStep} / {WIZARD_STEPS.length}
                        </span>
                      )}

                      {currentStep < WIZARD_STEPS.length ? (
                        <Button type="button" onClick={handleNextStep}>
                          Sonraki Adım
                          <ArrowRight className="ml-1.5 h-4 w-4" />
                        </Button>
                      ) : (
                        <Button type="submit" disabled={loading}>
                          {loading ? (
                            <>
                              <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                              {t.registering || "Gönderiliyor..."}
                            </>
                          ) : (
                            t.create_seller_account || "Başvuruyu Tamamla"
                          )}
                        </Button>
                      )}
                    </div>

                    <p className="text-center text-xs text-muted-foreground">
                      {t.already_have_account}{" "}
                      <a
                        href="https://panel.sportoonline.com/tr/seller/signin"
                        className="font-medium text-primary hover:underline"
                      >
                        {t.login}
                      </a>
                    </p>
                  </form>

                  {currentStep === 1 && showSocialButtons && (
                    <div className="mt-4">
                      <Suspense>
                        <SocialLoginButtons
                          translations={{
                            or: t.or || "Veya",
                            google: t.google || "Google ile devam et",
                            facebook: t.facebook || "Facebook ile devam et",
                            social_error: t.social_error || "Sosyal giriş başarısız",
                          }}
                          showGoogle={showGoogle}
                          showFacebook={showFacebook}
                          googleClientId={siteInfo?.com_google_app_id}
                        />
                      </Suspense>
                    </div>
                  )}
                </>
              )}
            </div>
          </div>
        </div>
      </section>

      {on_board_section && on_board_section.steps?.length > 0 && (
        <section className="border-b bg-background py-14">
          <div className="container">
            <div className="mx-auto max-w-3xl text-center">
              <h2 className="text-2xl font-bold tracking-tight lg:text-3xl">
                {on_board_section.title}
              </h2>
              <p className="mt-2 text-muted-foreground">{on_board_section.subtitle}</p>
            </div>
            <div className="mx-auto mt-10 grid max-w-5xl gap-6 sm:grid-cols-2 lg:grid-cols-3">
              {on_board_section.steps.map((step, i) => (
                <div key={i} className="rounded-lg border p-6 text-center">
                  <div className="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-full bg-primary/10 text-lg font-bold text-primary">
                    {i + 1}
                  </div>
                  <h3 className="font-semibold">{step.title}</h3>
                  <p className="mt-2 text-sm text-muted-foreground">{step.subtitle}</p>
                </div>
              ))}
            </div>
          </div>
        </section>
      )}

      {faq_section && faq_section.steps?.length > 0 && (
        <section className="border-b bg-muted/30 py-14">
          <div className="container">
            <div className="mx-auto max-w-3xl text-center">
              <h2 className="text-2xl font-bold tracking-tight lg:text-3xl">{faq_section.title}</h2>
              <p className="mt-2 text-muted-foreground">{faq_section.subtitle}</p>
            </div>
            <div className="mx-auto mt-8 max-w-3xl">
              <Accordion type="single" collapsible className="space-y-3">
                {faq_section.steps.map((faq, i) => (
                  <AccordionItem
                    key={i}
                    value={`item-${i}`}
                    className="rounded-lg border bg-background px-6"
                  >
                    <AccordionTrigger className="hover:no-underline">
                      <span className="text-left font-medium">{faq.question}</span>
                    </AccordionTrigger>
                    <AccordionContent className="text-sm text-muted-foreground">
                      {faq.answer}
                    </AccordionContent>
                  </AccordionItem>
                ))}
              </Accordion>
            </div>
          </div>
        </section>
      )}

      <section className="bg-background py-14">
        <div className="container">
          <div className="mx-auto max-w-3xl text-center">
            <h2 className="text-2xl font-bold tracking-tight lg:text-3xl">
              {contact_section?.title || t.contact_title}
            </h2>
            <p className="mt-2 text-muted-foreground">
              {contact_section?.subtitle || t.contact_subtitle}
            </p>
            <div className="mt-8 flex flex-wrap items-center justify-center gap-4">
              <Button asChild size="lg">
                <Link href={ROUTES.CONTACT}>
                  <MessageSquare className="mr-2 h-4 w-4" />
                  {t.contact_us}
                </Link>
              </Button>
              <Button asChild variant="outline" size="lg">
                <Link href={ROUTES.ABOUT}>
                  <HelpCircle className="mr-2 h-4 w-4" />
                  {t.more_info}
                </Link>
              </Button>
            </div>
          </div>
        </div>
      </section>
    </div>
  );
}
