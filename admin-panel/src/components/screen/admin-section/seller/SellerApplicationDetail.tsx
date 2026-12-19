"use client";
import { Badge, Button, Card, CardContent, Textarea } from "@/components/ui";
import { Routes } from "@/config/routes";
import { API_ENDPOINTS } from "@/endpoints/AdminApiEndPoints";
import {
  useSellerApplicationDetailsQuery,
  useSellerApplicationApprove,
  useSellerApplicationReject,
  useSellerApplicationUnderReview,
  useSellerApplicationRequestDocs,
  useSellerApplicationSuspend,
  useSellerApplicationInternalNote,
  useSellerApplicationDocumentReview,
} from "@/modules/admin-section/seller/seller-application.action";
import { useSellerApplicationDocumentService } from "@/modules/admin-section/seller/seller-application.service";
import {
  ArrowLeft,
  Building2,
  CheckCircle2,
  Clock,
  CreditCard,
  Download,
  FileText,
  Lock,
  MapPin,
  PauseCircle,
  SearchCheck,
  ShieldAlert,
  User,
  XCircle,
} from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import React, { useEffect, useState } from "react";
import ConfirmationModal from "@/components/blocks/shared/ConfirmationModal";
import ApplicationRejectModal from "@/components/blocks/admin-section/seller/modal/ApplicationRejectModal";
import Loader from "@/components/molecules/Loader";
import { toast } from "react-toastify";

const DOC_TYPE_OPTIONS: Array<{ key: string; label: string }> = [
  { key: "vergi_levhasi", label: "Güncel Vergi Levhası" },
  { key: "imza_sirkuleri", label: "İmza Sirküleri / Beyannamesi" },
  { key: "ticaret_sicil", label: "Ticaret Sicil Gazetesi" },
  { key: "faaliyet_belgesi", label: "Oda / Faaliyet Belgesi" },
  { key: "kimlik_belgesi", label: "Yetkili Kimlik Fotokopisi" },
  { key: "marka_yetki", label: "Marka Tescil / Yetkili Satıcı Belgesi" },
  { key: "diger", label: "IBAN / Diğer Destekleyici Belge" },
];

const COMPANY_TYPE_LABELS: Record<string, string> = {
  sahis: "Şahıs İşletmesi",
  limited: "Limited Şirket",
  anonim: "Anonim Şirket",
  bireysel: "Bireysel Satıcı (TCKN)",
  diger: "Diğer",
};

const ROLE_LABELS: Record<string, string> = {
  uretici: "Üretici",
  distributor: "Yetkili Distribütör",
  marka_sahibi: "Marka Sahibi",
  perakendeci: "Perakendeci / Bayi",
};

function renderStatusBadge(status: number, label?: string) {
  switch (status) {
    case 0:
      return (
        <Badge className="bg-yellow-50 border border-yellow-500 text-yellow-700">
          {label || "Beklemede"}
        </Badge>
      );
    case 3:
      return (
        <Badge className="bg-blue-50 border border-blue-500 text-blue-700">
          {label || "İncelemede"}
        </Badge>
      );
    case 4:
      return (
        <Badge className="bg-orange-50 border border-orange-500 text-orange-700">
          {label || "Eksik Belge"}
        </Badge>
      );
    case 5:
      return (
        <Badge className="bg-indigo-50 border border-indigo-500 text-indigo-700">
          {label || "Yeniden İnceleme"}
        </Badge>
      );
    case 1:
      return (
        <Badge className="bg-green-50 border border-green-500 text-green-600">
          {label || "Onaylandı"}
        </Badge>
      );
    case 6:
      return (
        <Badge className="bg-slate-100 border border-slate-400 text-slate-700">
          {label || "Askıda"}
        </Badge>
      );
    default:
      return (
        <Badge className="bg-red-50 border border-red-500 text-red-600">
          {label || "Reddedildi"}
        </Badge>
      );
  }
}

const SellerApplicationDetail = ({ id }: { id: string }) => {
  const router = useRouter();
  const { application, isPending, refetch } = useSellerApplicationDetailsQuery(id);
  const { mutate: approveApplication, isPending: isApproving } =
    useSellerApplicationApprove();
  const { mutate: rejectApplication, isPending: isRejecting } =
    useSellerApplicationReject();
  const { mutate: markUnderReview, isPending: isMarkingReview } =
    useSellerApplicationUnderReview();
  const { mutate: requestMissingDocs, isPending: isRequestingDocs } =
    useSellerApplicationRequestDocs();
  const { mutate: suspendApplication, isPending: isSuspending } =
    useSellerApplicationSuspend();
  const { mutate: saveInternalNote, isPending: isSavingNote } =
    useSellerApplicationInternalNote();
  const { mutate: reviewDoc, isPending: isReviewingDoc } =
    useSellerApplicationDocumentReview();
  const { getAxiosInstance } = useSellerApplicationDocumentService();

  const [showMissingDocsPanel, setShowMissingDocsPanel] = useState(false);
  const [selectedMissingDocs, setSelectedMissingDocs] = useState<string[]>([]);
  const [missingDocsNote, setMissingDocsNote] = useState("");

  const [showSuspendPanel, setShowSuspendPanel] = useState(false);
  const [suspendNote, setSuspendNote] = useState("");

  const [internalNoteDraft, setInternalNoteDraft] = useState("");

  useEffect(() => {
    if (application) {
      setInternalNoteDraft(application.internal_note ?? "");
    }
  }, [application]);

  const handleApprove = () => {
    approveApplication(
      { id },
      {
        onSuccess: () => router.push(Routes.SellerApplications),
      }
    );
  };

  const handleReject = (note: string) => {
    rejectApplication(
      { id, admin_note: note },
      {
        onSuccess: () => router.push(Routes.SellerApplications),
      }
    );
  };

  const handleMarkUnderReview = () => {
    markUnderReview(
      { id },
      {
        onSuccess: () => {
          refetch();
        },
      }
    );
  };

  const handleRequestMissingDocs = () => {
    if (!missingDocsNote.trim()) {
      toast.error("Başvuru sahibine iletilecek açıklama zorunludur.");
      return;
    }
    requestMissingDocs(
      {
        id,
        admin_note: missingDocsNote.trim(),
        missing_docs_list: selectedMissingDocs,
      },
      {
        onSuccess: () => {
          setShowMissingDocsPanel(false);
          setMissingDocsNote("");
          setSelectedMissingDocs([]);
          refetch();
        },
      }
    );
  };

  const handleSuspend = () => {
    if (!suspendNote.trim()) {
      toast.error("Askıya alma gerekçesi zorunludur.");
      return;
    }
    suspendApplication(
      { id, admin_note: suspendNote.trim() },
      {
        onSuccess: () => {
          setShowSuspendPanel(false);
          setSuspendNote("");
          refetch();
        },
      }
    );
  };

  const handleSaveInternalNote = () => {
    saveInternalNote(
      { id, internal_note: internalNoteDraft },
      {
        onSuccess: () => {
          refetch();
        },
      }
    );
  };

  const handleDownloadDocument = async (docId: number, originalName: string) => {
    try {
      const api = getAxiosInstance();
      const response = await api.get(
        `${API_ENDPOINTS.ADMIN_SELLER_APPLICATION_DOCUMENTS}/${docId}/download`,
        { responseType: "blob" }
      );
      const blobUrl = window.URL.createObjectURL(new Blob([response.data]));
      const anchor = document.createElement("a");
      anchor.href = blobUrl;
      anchor.download = originalName;
      document.body.appendChild(anchor);
      anchor.click();
      anchor.remove();
      window.URL.revokeObjectURL(blobUrl);
    } catch {
      toast.error("Belge indirilemedi.");
    }
  };

  if (isPending) {
    return <Loader />;
  }

  if (!application) {
    return (
      <Card>
        <CardContent className="p-6 text-center">
          Başvuru bulunamadı.
        </CardContent>
      </Card>
    );
  }

  const canReview = [0, 3, 4, 5].includes(application.status);
  const canStartReview = [0, 5].includes(application.status);

  return (
    <div className="space-y-4">
      {/* Header & Aksiyonlar */}
      <Card>
        <CardContent className="flex flex-col gap-3 p-4 lg:flex-row lg:items-center lg:justify-between">
          <div className="flex flex-wrap items-center gap-3">
            <Link href={Routes.SellerApplications}>
              <Button variant="outline" size="sm">
                <ArrowLeft width={16} height={16} />
              </Button>
            </Link>
            <div>
              <h1 className="text-lg md:text-2xl font-semibold">Başvuru Detayı</h1>
              {application.tracking_code && (
                <p className="font-mono text-xs text-gray-500">
                  Takip Kodu: {application.tracking_code}
                </p>
              )}
            </div>
            {renderStatusBadge(application.status, application.status_label)}
          </div>

          <div className="flex flex-wrap gap-2">
            {canStartReview && (
              <Button
                variant="outline"
                onClick={handleMarkUnderReview}
                disabled={isMarkingReview}
              >
                <SearchCheck className="mr-1.5 h-4 w-4" />
                İncelemeye Al
              </Button>
            )}

            {canReview && (
              <Button
                variant="outline"
                onClick={() => setShowMissingDocsPanel((v) => !v)}
              >
                <ShieldAlert className="mr-1.5 h-4 w-4 text-orange-600" />
                Eksik Belge İste
              </Button>
            )}

            {(canReview || application.status === 6) && (
              <ConfirmationModal
                trigger={
                  <Button className="bg-green-600 hover:bg-green-700 text-white">
                    Onayla
                  </Button>
                }
                onSave={handleApprove}
                loading={isApproving}
                title="Başvuruyu Onayla"
                subTitle="Bu satıcı başvurusunu onaylamak istediğinize emin misiniz? Satıcı hesabı aktif edilecek ve iyzico pazaryeri açıksa alt üye işyeri kaydı oluşturulacaktır."
              />
            )}

            {canReview && (
              <ApplicationRejectModal
                trigger={<Button variant="destructive">Reddet</Button>}
                onReject={handleReject}
                loading={isRejecting}
              />
            )}

            {application.status === 1 && (
              <Button
                variant="outline"
                onClick={() => setShowSuspendPanel((v) => !v)}
              >
                <PauseCircle className="mr-1.5 h-4 w-4 text-red-600" />
                Askıya Al
              </Button>
            )}
          </div>
        </CardContent>
      </Card>

      {/* Eksik Belge Talebi Paneli */}
      {showMissingDocsPanel && (
        <Card className="border-orange-300 bg-orange-50/40">
          <CardContent className="space-y-3 p-4">
            <h2 className="text-sm font-semibold">Eksik Belge / Bilgi Talebi</h2>
            <div className="flex flex-wrap gap-2">
              {DOC_TYPE_OPTIONS.map((item) => {
                const selected = selectedMissingDocs.includes(item.key);
                return (
                  <button
                    key={item.key}
                    type="button"
                    onClick={() =>
                      setSelectedMissingDocs((prev) =>
                        prev.includes(item.key)
                          ? prev.filter((k) => k !== item.key)
                          : [...prev, item.key]
                      )
                    }
                    className={`rounded-md border px-2.5 py-1 text-xs font-medium ${
                      selected
                        ? "border-orange-600 bg-orange-600 text-white"
                        : "border-gray-300 bg-white text-gray-700"
                    }`}
                  >
                    {item.label}
                  </button>
                );
              })}
            </div>
            <Textarea
              rows={3}
              value={missingDocsNote}
              onChange={(e) => setMissingDocsNote(e.target.value)}
              placeholder="Başvuru sahibine iletilecek açık gerekçe ve talep edilen eksikleri yazın..."
            />
            <div className="flex gap-2">
              <Button
                onClick={handleRequestMissingDocs}
                disabled={isRequestingDocs}
              >
                Talebi Kaydet ve Bildir
              </Button>
              <Button
                variant="outline"
                onClick={() => setShowMissingDocsPanel(false)}
              >
                Vazgeç
              </Button>
            </div>
          </CardContent>
        </Card>
      )}

      {/* Askıya Alma Paneli */}
      {showSuspendPanel && (
        <Card className="border-red-300 bg-red-50/40">
          <CardContent className="space-y-3 p-4">
            <h2 className="text-sm font-semibold text-red-800">
              Satıcı Başvurusunu / Hesabını Askıya Al
            </h2>
            <Textarea
              rows={2}
              value={suspendNote}
              onChange={(e) => setSuspendNote(e.target.value)}
              placeholder="Askıya alma gerekçesi..."
            />
            <div className="flex gap-2">
              <Button
                variant="destructive"
                onClick={handleSuspend}
                disabled={isSuspending}
              >
                Askıya Almayı Onayla
              </Button>
              <Button
                variant="outline"
                onClick={() => setShowSuspendPanel(false)}
              >
                Vazgeç
              </Button>
            </div>
          </CardContent>
        </Card>
      )}

      <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
        {/* Kişisel Bilgiler */}
        <Card>
          <CardContent className="p-4">
            <h2 className="text-base font-semibold mb-4 flex items-center gap-2">
              <User width={18} height={18} /> Kişisel &amp; Onay Bilgileri
            </h2>
            <div className="space-y-3">
              <InfoRow
                label="Ad Soyad"
                value={`${application.user?.first_name ?? ""} ${application.user?.last_name ?? ""}`}
              />
              <InfoRow label="E-posta" value={application.user?.email || "-"} />
              <InfoRow label="Telefon" value={application.user?.phone || "-"} />
              <InfoRow
                label="Başvuru Tarihi"
                value={
                  application.created_at
                    ? new Date(application.created_at).toLocaleString("tr-TR")
                    : "-"
                }
              />
              <InfoRow
                label="Kaynak / UTM"
                value={
                  [
                    application.utm?.source,
                    application.utm?.campaign,
                    application.utm?.referral_code
                      ? `Ref: ${application.utm.referral_code}`
                      : null,
                  ]
                    .filter(Boolean)
                    .join(" · ") || "-"
                }
              />
              <InfoRow
                label="KVKK Onayları"
                value={
                  [
                    application.consents?.disclosure_at ? "Aydınlatma ✓" : null,
                    application.consents?.membership_at ? "Sözleşme ✓" : null,
                    application.consents?.kvkk_at ? "Açık Rıza ✓" : null,
                    application.consents?.marketing_at ? "Ticari İleti ✓" : null,
                  ]
                    .filter(Boolean)
                    .join(" · ") || (application.consents?.consent_at ? "Kayıtlı" : "-")
                }
              />
            </div>
          </CardContent>
        </Card>

        {/* Şirket & Profil Bilgileri */}
        <Card>
          <CardContent className="p-4">
            <h2 className="text-base font-semibold mb-4 flex items-center gap-2">
              <Building2 width={18} height={18} /> Firma, Vergi ve Mağaza Profili
            </h2>
            <div className="space-y-3">
              <InfoRow
                label="İşletme Türü"
                value={
                  COMPANY_TYPE_LABELS[application.company_type || ""] ||
                  (application.business_type === "individual" ? "Bireysel" : "Şirket")
                }
              />
              <InfoRow
                label="Satıcı Rolü"
                value={ROLE_LABELS[application.seller_role || ""] || application.seller_role || "-"}
              />
              {application.business_type !== "individual" && (
                <InfoRow label="Şirket Adı" value={application.company_name || "-"} />
              )}
              <InfoRow label="Marka / Mağaza" value={application.brand_name || "-"} />
              <InfoRow label="Kategoriler" value={application.sector || "-"} />
              <InfoRow label="Marka Portföyü" value={application.brands_summary || "-"} />
              <InfoRow
                label="Tahmini SKU"
                value={application.estimated_sku_count || "-"}
              />
              <InfoRow
                label={application.business_type === "individual" ? "TC Kimlik No" : "Vergi No"}
                value={application.tax_number || "-"}
              />
              {application.business_type !== "individual" && (
                <>
                  <InfoRow label="Vergi Dairesi" value={application.tax_office || "-"} />
                  <InfoRow label="MERSİS No" value={application.mersis_number || "-"} />
                </>
              )}
              <InfoRow label="Web Sitesi" value={application.website_url || "-"} />
            </div>
          </CardContent>
        </Card>

        {/* Adres Bilgileri */}
        <Card>
          <CardContent className="p-4">
            <h2 className="text-base font-semibold mb-4 flex items-center gap-2">
              <MapPin width={18} height={18} /> Adres Bilgileri
            </h2>
            <div className="space-y-3">
              <InfoRow label="Ülke" value={application.address?.country || "Türkiye"} />
              <InfoRow label="İl / İlçe" value={`${application.address?.city || "-"} / ${application.address?.district || "-"}`} />
              <InfoRow label="Posta Kodu" value={application.address?.postal_code || "-"} />
              <InfoRow label="Adres" value={application.address?.address_line1 || "-"} />
              <InfoRow label="Adres 2" value={application.address?.address_line2 || "-"} />
            </div>
          </CardContent>
        </Card>

        {/* Banka Bilgileri */}
        <Card>
          <CardContent className="p-4">
            <h2 className="text-base font-semibold mb-4 flex items-center gap-2">
              <CreditCard width={18} height={18} /> Banka &amp; iyzico Bilgileri
            </h2>
            <div className="space-y-3">
              <InfoRow label="Banka" value={application.bank?.bank_name || "Henüz girilmedi"} />
              <InfoRow label="Hesap Sahibi" value={application.bank?.account_holder || "-"} />
              <InfoRow label="IBAN" value={application.bank?.iban || "Eksik (onay öncesi gerekli)"} />
              <InfoRow
                label="iyzico Sub-Merchant"
                value={application.iyzico_sub_merchant_key || "Oluşturulmadı"}
              />
            </div>
          </CardContent>
        </Card>
      </div>

      {/* Yüklenen Belgeler (Özel Kasa) */}
      <Card>
        <CardContent className="p-4 space-y-3">
          <h2 className="text-base font-semibold flex items-center gap-2">
            <FileText width={18} height={18} /> Yüklenen Belgeler ({application.documents?.length ?? 0})
          </h2>
          {!application.documents || application.documents.length === 0 ? (
            <p className="text-sm text-gray-500">Henüz belge yüklenmemiş.</p>
          ) : (
            <div className="divide-y rounded-md border">
              {application.documents.map((doc) => (
                <div
                  key={doc.id}
                  className="flex flex-col gap-2 p-3 sm:flex-row sm:items-center sm:justify-between"
                >
                  <div>
                    <p className="text-sm font-medium">{doc.doc_type_label}</p>
                    <p className="text-xs text-gray-500">
                      {doc.original_name} · {(doc.file_size / 1024).toFixed(1)} KB · Durum:{" "}
                      <span className="font-semibold">{doc.status}</span>
                    </p>
                  </div>
                  <div className="flex flex-wrap gap-2">
                    <Button
                      size="sm"
                      variant="outline"
                      onClick={() => handleDownloadDocument(doc.id, doc.original_name)}
                    >
                      <Download className="mr-1 h-3.5 w-3.5" />
                      İndir
                    </Button>
                    <Button
                      size="sm"
                      variant="outline"
                      disabled={isReviewingDoc}
                      onClick={() =>
                        reviewDoc(
                          { docId: doc.id, status: "approved" },
                          { onSuccess: () => refetch() }
                        )
                      }
                    >
                      <CheckCircle2 className="mr-1 h-3.5 w-3.5 text-green-600" />
                      Onayla
                    </Button>
                    <Button
                      size="sm"
                      variant="outline"
                      disabled={isReviewingDoc}
                      onClick={() =>
                        reviewDoc(
                          { docId: doc.id, status: "rejected", review_note: "Belge okunaksız veya geçersiz." },
                          { onSuccess: () => refetch() }
                        )
                      }
                    >
                      <XCircle className="mr-1 h-3.5 w-3.5 text-red-600" />
                      Reddet
                    </Button>
                  </div>
                </div>
              ))}
            </div>
          )}
        </CardContent>
      </Card>

      {/* İç Not (Admin Only) & Başvuru / Karar Notları */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <Card>
          <CardContent className="p-4 space-y-3">
            <h2 className="text-base font-semibold flex items-center gap-2">
              <Lock width={16} height={16} /> Operasyon İç Notu (Satıcıya Gösterilmez)
            </h2>
            <Textarea
              rows={3}
              value={internalNoteDraft}
              onChange={(e) => setInternalNoteDraft(e.target.value)}
              placeholder="İç değerlendirme notları, telefon görüşmesi özeti, doğrulama kayıtları..."
            />
            <Button
              size="sm"
              variant="outline"
              onClick={handleSaveInternalNote}
              disabled={isSavingNote}
            >
              İç Notu Kaydet
            </Button>
          </CardContent>
        </Card>

        <Card>
          <CardContent className="p-4 space-y-3">
            <h2 className="text-base font-semibold">Başvuru &amp; Karar Notları</h2>
            {application.note && (
              <div>
                <p className="text-xs font-semibold text-gray-500">Satıcı Başvuru Notu</p>
                <p className="text-sm whitespace-pre-wrap">{application.note}</p>
              </div>
            )}
            {application.admin_note && (
              <div>
                <p className="text-xs font-semibold text-gray-500">Satıcıya İletilen Admin Notu</p>
                <p className="text-sm whitespace-pre-wrap">{application.admin_note}</p>
              </div>
            )}
            {!application.note && !application.admin_note && (
              <p className="text-sm text-gray-500">Henüz not girilmedi.</p>
            )}
          </CardContent>
        </Card>
      </div>

      {/* Audit Trail / İşlem Geçmişi */}
      {application.events && application.events.length > 0 && (
        <Card>
          <CardContent className="p-4">
            <h2 className="text-base font-semibold mb-3 flex items-center gap-2">
              <Clock width={18} height={18} /> İşlem Geçmişi (Audit Log)
            </h2>
            <ol className="space-y-2 border-l-2 border-gray-200 pl-4 text-xs">
              {application.events.map((ev) => (
                <li key={ev.id}>
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="font-semibold">{ev.event_type}</span>
                    {ev.is_internal && (
                      <Badge className="bg-slate-100 text-slate-700 border border-slate-300 text-[10px]">
                        İç Kayıt
                      </Badge>
                    )}
                    {ev.actor_name && (
                      <span className="text-gray-500">({ev.actor_name})</span>
                    )}
                    <span className="text-gray-400">
                      {ev.created_at ? new Date(ev.created_at).toLocaleString("tr-TR") : ""}
                    </span>
                  </div>
                  {ev.note && <p className="mt-0.5 text-gray-700 dark:text-gray-300">{ev.note}</p>}
                </li>
              ))}
            </ol>
          </CardContent>
        </Card>
      )}
    </div>
  );
};

const InfoRow = ({ label, value }: { label: string; value: string }) => (
  <div className="flex flex-col sm:flex-row sm:items-center gap-1">
    <span className="text-sm text-gray-500 dark:text-gray-400 sm:w-40 shrink-0">
      {label}:
    </span>
    <span className="text-sm font-medium text-gray-800 dark:text-gray-200 break-words">
      {value}
    </span>
  </div>
);

export default SellerApplicationDetail;
