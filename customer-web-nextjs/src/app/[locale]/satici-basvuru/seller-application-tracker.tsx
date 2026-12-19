"use client";

import { useState } from "react";
import {
  AlertCircle,
  CheckCircle2,
  Clock,
  FileText,
  Loader2,
  Search,
  Send,
  ShieldCheck,
  Upload,
} from "lucide-react";
import { API_ENDPOINTS } from "@/endpoints/api-endpoints";
import { getApiBaseUrl } from "@/lib/api-url";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";

export interface PublicApplicationDocument {
  id: number;
  doc_type: string;
  doc_type_label: string;
  original_name: string;
  file_size: number;
  status: string;
  review_note: string | null;
  created_at: string | null;
}

export interface PublicApplicationEvent {
  event_type: string;
  from_status: number | null;
  to_status: number | null;
  note: string | null;
  created_at: string | null;
}

export interface PublicApplicationStatusData {
  tracking_code: string;
  status: number;
  status_key: string;
  status_label: string;
  can_resubmit: boolean;
  can_upload_documents: boolean;
  company_name: string | null;
  brand_name: string | null;
  company_type: string;
  seller_role: string | null;
  sector: string | null;
  masked_tax_number: string | null;
  masked_iban: string | null;
  has_bank_info: boolean;
  admin_note: string | null;
  missing_docs_list: string[];
  documents: PublicApplicationDocument[];
  timeline: PublicApplicationEvent[];
  created_at: string | null;
  reviewed_at: string | null;
  resubmitted_at: string | null;
}

interface SellerApplicationTrackerProps {
  initialTrackingCode?: string;
  initialEmail?: string;
  documentTypes: Record<string, string>;
}

const STATUS_BADGE_CLASSES: Record<string, string> = {
  pending: "border-amber-300 bg-amber-50 text-amber-800",
  under_review: "border-blue-300 bg-blue-50 text-blue-800",
  missing_docs: "border-orange-300 bg-orange-50 text-orange-800",
  resubmitted: "border-indigo-300 bg-indigo-50 text-indigo-800",
  approved: "border-emerald-300 bg-emerald-50 text-emerald-800",
  rejected: "border-red-300 bg-red-50 text-red-800",
  suspended: "border-slate-300 bg-slate-100 text-slate-800",
};

const DOC_STATUS_LABELS: Record<string, string> = {
  pending: "İnceleniyor",
  approved: "Onaylandı",
  rejected: "Reddedildi",
};

function formatDateTr(iso: string | null): string {
  if (!iso) return "-";
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return iso;
  return date.toLocaleString("tr-TR", {
    year: "numeric",
    month: "short",
    day: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  });
}

function formatFileSize(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

export function SellerApplicationTracker({
  initialTrackingCode = "",
  initialEmail = "",
  documentTypes,
}: SellerApplicationTrackerProps) {
  const [trackingCode, setTrackingCode] = useState(initialTrackingCode);
  const [email, setEmail] = useState(initialEmail);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState("");
  const [statusData, setStatusData] = useState<PublicApplicationStatusData | null>(null);

  const [selectedDocType, setSelectedDocType] = useState("vergi_levhasi");
  const [selectedFile, setSelectedFile] = useState<File | null>(null);
  const [uploading, setUploading] = useState(false);
  const [uploadFeedback, setUploadFeedback] = useState("");

  const [resubmitBankName, setResubmitBankName] = useState("");
  const [resubmitAccountHolder, setResubmitAccountHolder] = useState("");
  const [resubmitIban, setResubmitIban] = useState("");
  const [resubmitNote, setResubmitNote] = useState("");
  const [resubmitting, setResubmitting] = useState(false);
  const [resubmitMessage, setResubmitMessage] = useState("");

  const fetchStatus = async (codeOverride?: string, emailOverride?: string) => {
    const code = (codeOverride ?? trackingCode).trim().toUpperCase();
    const mail = (emailOverride ?? email).trim();
    if (!code || !mail) {
      setError("Takip kodu ve başvuru e-posta adresini birlikte girin.");
      return;
    }

    setLoading(true);
    setError("");
    setResubmitMessage("");

    try {
      const response = await fetch(
        `${getApiBaseUrl()}${API_ENDPOINTS.SELLER_ONBOARDING_STATUS}`,
        {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({ tracking_code: code, email: mail }),
        }
      );
      const payload = (await response.json()) as {
        status?: boolean;
        message?: string;
        data?: PublicApplicationStatusData;
      };

      if (!response.ok || !payload.status || !payload.data) {
        setStatusData(null);
        setError(payload.message || "Başvuru kaydı bulunamadı.");
        return;
      }

      setStatusData(payload.data);
    } catch {
      setError("Durum sorgulanırken bağlantı hatası oluştu. Lütfen tekrar deneyin.");
    } finally {
      setLoading(false);
    }
  };

  const handleLookupSubmit = async (event: React.FormEvent) => {
    event.preventDefault();
    await fetchStatus();
  };

  const handleUploadDocument = async (event: React.FormEvent) => {
    event.preventDefault();
    if (!statusData || !selectedFile) return;

    if (selectedFile.size > 5 * 1024 * 1024) {
      setUploadFeedback("Belge boyutu en fazla 5 MB olabilir.");
      return;
    }

    setUploading(true);
    setUploadFeedback("");
    try {
      const formData = new FormData();
      formData.append("tracking_code", statusData.tracking_code);
      formData.append("email", email.trim());
      formData.append("doc_type", selectedDocType);
      formData.append("file", selectedFile);

      const response = await fetch(
        `${getApiBaseUrl()}${API_ENDPOINTS.SELLER_ONBOARDING_DOCUMENTS}`,
        {
          method: "POST",
          body: formData,
        }
      );
      const payload = (await response.json()) as { status?: boolean; message?: string };

      if (!response.ok || !payload.status) {
        setUploadFeedback(payload.message || "Belge yüklenemedi.");
        return;
      }

      setSelectedFile(null);
      setUploadFeedback("Belge güvenli olarak yüklendi.");
      await fetchStatus(statusData.tracking_code, email);
    } catch {
      setUploadFeedback("Belge yüklenirken hata oluştu.");
    } finally {
      setUploading(false);
    }
  };

  const handleResubmit = async (event: React.FormEvent) => {
    event.preventDefault();
    if (!statusData) return;

    setResubmitting(true);
    setResubmitMessage("");
    setError("");

    try {
      const response = await fetch(
        `${getApiBaseUrl()}${API_ENDPOINTS.SELLER_ONBOARDING_RESUBMIT}`,
        {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({
            tracking_code: statusData.tracking_code,
            email: email.trim(),
            bank_name: resubmitBankName.trim() || undefined,
            bank_account_holder: resubmitAccountHolder.trim() || undefined,
            bank_iban: resubmitIban.trim() || undefined,
            note: resubmitNote.trim() || undefined,
          }),
        }
      );
      const payload = (await response.json()) as {
        status?: boolean;
        message?: string;
        data?: PublicApplicationStatusData;
      };

      if (!response.ok || !payload.status || !payload.data) {
        setError(payload.message || "Yeniden gönderim başarısız oldu.");
        return;
      }

      setStatusData(payload.data);
      setResubmitMessage(payload.message || "Başvurunuz yeniden incelemeye alındı.");
      setResubmitNote("");
    } catch {
      setError("Yeniden gönderim sırasında bağlantı hatası oluştu.");
    } finally {
      setResubmitting(false);
    }
  };

  return (
    <div className="space-y-6">
      <form
        onSubmit={handleLookupSubmit}
        className="space-y-4 rounded-lg border border-[#e6ebf3] bg-[#fafbfd] p-4"
      >
        <div className="flex items-start gap-2.5">
          <ShieldCheck className="mt-0.5 h-5 w-5 shrink-0 text-primary" />
          <div>
            <h2 className="text-base font-semibold text-foreground">
              Başvuru Durumu Sorgula ve Eksik Belge Tamamla
            </h2>
            <p className="text-xs text-muted-foreground">
              Güvenliğiniz için takip kodunuz ve başvuru sırasında kullandığınız e-posta
              adresi birlikte doğrulanır. Hassas vergi/IBAN verileri maskelenerek gösterilir.
            </p>
          </div>
        </div>

        <div className="grid gap-3 sm:grid-cols-2">
          <div>
            <Label htmlFor="tracker_code">Başvuru Takip Kodu *</Label>
            <Input
              id="tracker_code"
              type="text"
              value={trackingCode}
              onChange={(event) => setTrackingCode(event.target.value.toUpperCase())}
              placeholder="Örn: SO-BAS-XXXXXXXX"
              className="mt-1 h-10 bg-white font-mono uppercase"
              required
            />
          </div>
          <div>
            <Label htmlFor="tracker_email">Başvuru E-posta Adresi *</Label>
            <Input
              id="tracker_email"
              type="email"
              value={email}
              onChange={(event) => setEmail(event.target.value)}
              placeholder="ornek@firma.com"
              className="mt-1 h-10 bg-white"
              required
            />
          </div>
        </div>

        {error && (
          <div className="flex items-center gap-2 rounded-md bg-destructive/10 p-3 text-xs text-destructive">
            <AlertCircle className="h-4 w-4 shrink-0" />
            <span>{error}</span>
          </div>
        )}

        <Button type="submit" disabled={loading} className="w-full sm:w-auto">
          {loading ? (
            <>
              <Loader2 className="mr-2 h-4 w-4 animate-spin" />
              Sorgulanıyor...
            </>
          ) : (
            <>
              <Search className="mr-2 h-4 w-4" />
              Durumu Sorgula
            </>
          )}
        </Button>
      </form>

      {statusData && (
        <div className="space-y-5">
          <div className="rounded-lg border bg-white p-4">
            <div className="flex flex-wrap items-center justify-between gap-2 border-b pb-3">
              <div>
                <p className="text-xs text-muted-foreground">Takip Kodu</p>
                <p className="font-mono text-base font-bold text-foreground">
                  {statusData.tracking_code}
                </p>
              </div>
              <span
                className={`inline-flex items-center rounded-full border px-3 py-1 text-xs font-semibold ${
                  STATUS_BADGE_CLASSES[statusData.status_key] ??
                  "border-slate-300 bg-slate-50 text-slate-700"
                }`}
              >
                {statusData.status_label}
              </span>
            </div>

            <div className="mt-3 grid gap-3 text-xs sm:grid-cols-2">
              <div>
                <span className="text-muted-foreground">Firma / Marka: </span>
                <span className="font-medium text-foreground">
                  {statusData.company_name || "-"}
                  {statusData.brand_name ? ` (${statusData.brand_name})` : ""}
                </span>
              </div>
              <div>
                <span className="text-muted-foreground">VKN / TCKN: </span>
                <span className="font-mono font-medium text-foreground">
                  {statusData.masked_tax_number || "-"}
                </span>
              </div>
              <div>
                <span className="text-muted-foreground">IBAN Durumu: </span>
                <span className="font-mono font-medium text-foreground">
                  {statusData.masked_iban || "Henüz girilmedi (onay öncesi tamamlanabilir)"}
                </span>
              </div>
              <div>
                <span className="text-muted-foreground">Başvuru Tarihi: </span>
                <span className="font-medium text-foreground">
                  {formatDateTr(statusData.created_at)}
                </span>
              </div>
            </div>

            {statusData.admin_note && (
              <div className="mt-4 rounded-md border border-amber-200 bg-amber-50/70 p-3 text-xs">
                <p className="font-semibold text-amber-900">Operasyon Değerlendirme Notu</p>
                <p className="mt-1 whitespace-pre-wrap text-amber-950/90">
                  {statusData.admin_note}
                </p>
                {statusData.missing_docs_list.length > 0 && (
                  <ul className="mt-2 list-disc pl-4 text-amber-950">
                    {statusData.missing_docs_list.map((docKey) => (
                      <li key={docKey}>{documentTypes[docKey] || docKey}</li>
                    ))}
                  </ul>
                )}
              </div>
            )}

            {statusData.status_key === "approved" && (
              <div className="mt-4 flex items-center justify-between gap-3 rounded-md border border-emerald-200 bg-emerald-50 p-3 text-xs text-emerald-900">
                <div className="flex items-center gap-2">
                  <CheckCircle2 className="h-4 w-4 shrink-0 text-emerald-600" />
                  <span>
                    Başvurunuz onaylandı. Satıcı panelinden giriş yaparak mağaza kurulumunuza başlayabilirsiniz.
                  </span>
                </div>
                <a
                  href="https://panel.sportoonline.com/tr/seller/signin"
                  className="shrink-0 rounded-md bg-emerald-600 px-3 py-1.5 font-medium text-white hover:bg-emerald-700"
                >
                  Satıcı Paneli
                </a>
              </div>
            )}
          </div>

          {statusData.can_upload_documents && (
            <div className="space-y-3 rounded-lg border bg-white p-4">
              <h3 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                <FileText className="h-4 w-4 text-primary" />
                Belgeler ({statusData.documents.length})
              </h3>

              {statusData.documents.length > 0 && (
                <div className="divide-y rounded-md border text-xs">
                  {statusData.documents.map((doc) => (
                    <div
                      key={doc.id}
                      className="flex flex-wrap items-center justify-between gap-2 px-3 py-2"
                    >
                      <div>
                        <p className="font-medium text-foreground">{doc.doc_type_label}</p>
                        <p className="text-muted-foreground">
                          {doc.original_name} · {formatFileSize(doc.file_size)}
                        </p>
                        {doc.review_note && (
                          <p className="text-amber-700">Not: {doc.review_note}</p>
                        )}
                      </div>
                      <span className="rounded bg-muted px-2 py-0.5 text-[11px] font-medium">
                        {DOC_STATUS_LABELS[doc.status] || doc.status}
                      </span>
                    </div>
                  ))}
                </div>
              )}

              <form onSubmit={handleUploadDocument} className="space-y-3 pt-2">
                <div className="grid gap-3 sm:grid-cols-2">
                  <div>
                    <Label htmlFor="upload_doc_type" className="text-xs">
                      Belge Türü
                    </Label>
                    <select
                      id="upload_doc_type"
                      value={selectedDocType}
                      onChange={(event) => setSelectedDocType(event.target.value)}
                      className="mt-1 flex h-10 w-full rounded-md border border-[#cfd8e3] bg-white px-3 text-xs"
                    >
                      {Object.entries(documentTypes).map(([key, label]) => (
                        <option key={key} value={key}>
                          {label}
                        </option>
                      ))}
                    </select>
                  </div>
                  <div>
                    <Label htmlFor="upload_doc_file" className="text-xs">
                      Dosya (PDF, JPG, PNG · maks. 5 MB)
                    </Label>
                    <Input
                      id="upload_doc_file"
                      type="file"
                      accept=".pdf,.jpg,.jpeg,.png"
                      onChange={(event) =>
                        setSelectedFile(event.target.files?.[0] ?? null)
                      }
                      className="mt-1 h-10 bg-white text-xs"
                    />
                  </div>
                </div>
                {uploadFeedback && (
                  <p className="text-xs font-medium text-primary">{uploadFeedback}</p>
                )}
                <Button
                  type="submit"
                  variant="outline"
                  size="sm"
                  disabled={uploading || !selectedFile}
                >
                  {uploading ? (
                    <>
                      <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" />
                      Yükleniyor...
                    </>
                  ) : (
                    <>
                      <Upload className="mr-1.5 h-3.5 w-3.5" />
                      Belgeyi Güvenli Yükle
                    </>
                  )}
                </Button>
              </form>
            </div>
          )}

          {statusData.can_resubmit && (
            <form
              onSubmit={handleResubmit}
              className="space-y-3 rounded-lg border border-orange-200 bg-orange-50/40 p-4"
            >
              <h3 className="text-sm font-semibold text-foreground">
                Eksik Bilgileri Tamamla ve Yeniden İncelemeye Gönder
              </h3>
              <p className="text-xs text-muted-foreground">
                Belgelerinizi yukarıdan yükledikten sonra eksik banka/IBAN bilgisi veya
                açıklamanızı ekleyip başvurunuzu yeniden incelemeye iletebilirsiniz.
              </p>

              <div className="grid gap-3 sm:grid-cols-3">
                <div>
                  <Label htmlFor="resubmit_bank" className="text-xs">
                    Banka Adı (İsteğe Bağlı)
                  </Label>
                  <Input
                    id="resubmit_bank"
                    value={resubmitBankName}
                    onChange={(event) => setResubmitBankName(event.target.value)}
                    className="mt-1 h-9 bg-white text-xs"
                  />
                </div>
                <div>
                  <Label htmlFor="resubmit_holder" className="text-xs">
                    Hesap Sahibi (İsteğe Bağlı)
                  </Label>
                  <Input
                    id="resubmit_holder"
                    value={resubmitAccountHolder}
                    onChange={(event) => setResubmitAccountHolder(event.target.value)}
                    className="mt-1 h-9 bg-white text-xs"
                  />
                </div>
                <div>
                  <Label htmlFor="resubmit_iban" className="text-xs">
                    TR IBAN (İsteğe Bağlı)
                  </Label>
                  <Input
                    id="resubmit_iban"
                    value={resubmitIban}
                    onChange={(event) => setResubmitIban(event.target.value.toUpperCase())}
                    placeholder="TR..."
                    className="mt-1 h-9 bg-white font-mono text-xs"
                  />
                </div>
              </div>

              <div>
                <Label htmlFor="resubmit_note" className="text-xs">
                  Operasyon Ekibine Notunuz
                </Label>
                <textarea
                  id="resubmit_note"
                  rows={2}
                  value={resubmitNote}
                  onChange={(event) => setResubmitNote(event.target.value)}
                  className="mt-1 w-full rounded-md border border-[#cfd8e3] bg-white px-3 py-2 text-xs"
                  placeholder="Yüklediğiniz belgeler veya güncellediğiniz bilgiler hakkında kısa not..."
                />
              </div>

              {resubmitMessage && (
                <p className="text-xs font-medium text-emerald-700">{resubmitMessage}</p>
              )}

              <Button type="submit" size="sm" disabled={resubmitting}>
                {resubmitting ? (
                  <>
                    <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" />
                    Gönderiliyor...
                  </>
                ) : (
                  <>
                    <Send className="mr-1.5 h-3.5 w-3.5" />
                    Yeniden İncelemeye Gönder
                  </>
                )}
              </Button>
            </form>
          )}

          {statusData.timeline.length > 0 && (
            <div className="rounded-lg border bg-white p-4">
              <h3 className="mb-3 flex items-center gap-2 text-sm font-semibold text-foreground">
                <Clock className="h-4 w-4 text-primary" />
                İşlem Geçmişi
              </h3>
              <ol className="space-y-2.5 border-l-2 border-primary/20 pl-4 text-xs">
                {statusData.timeline.map((eventItem, idx) => (
                  <li key={`${eventItem.event_type}-${idx}`}>
                    <p className="font-medium text-foreground">
                      {eventItem.note || eventItem.event_type}
                    </p>
                    <p className="text-[11px] text-muted-foreground">
                      {formatDateTr(eventItem.created_at)}
                    </p>
                  </li>
                ))}
              </ol>
            </div>
          )}
        </div>
      )}
    </div>
  );
}
