"use client";

import { Camera, Gift } from "lucide-react";
import { Link } from "@/i18n/routing";
import {
  formatLoyaltyPoints,
  formatLoyaltyValue,
} from "@/modules/loyalty/loyalty-format";
import { useLoyaltyCampaignQuery } from "@/modules/loyalty/loyalty.service";

interface Props {
  variant?: "full" | "compact";
  className?: string;
}

export function ReviewRewardBanner({ variant = "full", className = "" }: Props) {
  const { data } = useLoyaltyCampaignQuery();
  const campaign = data?.data;

  if (!campaign?.active) return null;

  const rewards = [
    {
      label: "Fotoğraflı değerlendirme",
      points: campaign.review_bonus_with_image,
      value: campaign.review_bonus_with_image_value,
    },
    {
      label: "Fotoğrafsız değerlendirme",
      points: campaign.review_bonus_no_image,
      value: campaign.review_bonus_no_image_value,
    },
  ].filter((reward) => reward.points > 0);

  if (rewards.length === 0) return null;

  const compact = variant === "compact";
  const Icon = compact ? Camera : Gift;

  return (
    <div
      className={`rounded-lg border border-primary/30 ${
        compact ? "bg-primary/5 p-3" : "bg-gradient-to-r from-primary/10 to-transparent p-4"
      } ${className}`}
    >
      <div className="flex items-start gap-3">
        <div className="rounded-full bg-primary/15 p-2">
          <Icon className="h-5 w-5 text-primary" />
        </div>
        <div className="min-w-0">
          <p className="font-semibold">Değerlendir, puan kazan</p>
          <ul className="mt-1 space-y-1 text-sm text-muted-foreground">
            {rewards.map(({ label, points, value }) => (
              <li key={label}>
                {label} <strong className="text-foreground">{formatLoyaltyPoints(points)} puan</strong>{" "}
                kazandırır{campaign.redeem_enabled && value > 0
                  ? ` (${formatLoyaltyValue(value)} indirim çeki karşılığı)`
                  : ""}.
              </li>
            ))}
          </ul>
          {campaign.redeem_enabled && !compact && (
            <div className="mt-2 space-y-1 text-sm text-muted-foreground">
              <p>
                En az <strong className="text-foreground">
                  {formatLoyaltyPoints(campaign.min_redeem_points)} kullanılabilir puan
                </strong>{" "}
                ile {formatLoyaltyValue(campaign.min_redeem_value)} tutarında indirim çeki
                oluşturabilirsiniz.
              </p>
              <p>
                {campaign.voucher_min_order > 0
                  ? `Çekler ${formatLoyaltyValue(campaign.voucher_min_order)} ve üzeri sepetlerde kullanılabilir ve `
                  : "Çekler "}
                {campaign.voucher_valid_days} gün geçerlidir.
              </p>
              {campaign.voucher_combination_rule && <p>{campaign.voucher_combination_rule}</p>}
            </div>
          )}
          <p className="mt-2 max-w-prose text-xs text-muted-foreground">
            {campaign.disclosure}{" "}
            {campaign.terms_url && (
              <Link
                href={campaign.terms_url}
                className="underline underline-offset-2 hover:text-foreground"
              >
                Puan Programı Koşulları
              </Link>
            )}
          </p>
        </div>
      </div>
    </div>
  );
}
