"use client";

import { useId, useState } from "react";
import { AxiosError } from "axios";
import { ImagePlus, Star } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Textarea } from "@/components/ui/textarea";
import { useSubmitReviewMutation } from "@/modules/product/product-review.service";
import styles from "./order-center.module.css";

export function OrderReviewForm({ orderId, storeId, targetId, type, onSaved }: {
  orderId: number;
  storeId: number;
  targetId: number;
  type: "product" | "store";
  onSaved: () => void;
}) {
  const field = useId();
  const [rating, setRating] = useState(0);
  const [text, setText] = useState("");
  const [photos, setPhotos] = useState<File[]>([]);
  const [photoError, setPhotoError] = useState("");
  const save = useSubmitReviewMutation();
  const saveError = save.error instanceof AxiosError ? save.error.response?.data?.message : null;

  return (
    <form className="space-y-3" onSubmit={(event) => {
      event.preventDefault();
      if (!rating || !text.trim() || save.isPending) return;
      save.mutate({
        order_id: orderId, store_id: storeId, reviewable_id: targetId,
        reviewable_type: type, review: text.trim(), rating,
        images: type === "product" ? photos : undefined,
      }, { onSuccess: onSaved });
    }}>
      <fieldset>
        <legend className="text-sm font-semibold">Puanınız</legend>
        <div className="flex flex-wrap gap-1">
          {[1, 2, 3, 4, 5].map(value => (
            <button type="button" key={value} aria-label={`${value} yıldız`} aria-pressed={rating === value}
              onClick={() => setRating(value)} className="grid size-11 place-items-center rounded text-[#12603c] hover:bg-[#d9eae1] focus-visible:outline focus-visible:outline-2">
              <Star className={`size-7 ${value <= rating ? "fill-current" : ""}`} aria-hidden="true" />
            </button>
          ))}
        </div>
      </fieldset>
      <label htmlFor={field} className="sr-only">Deneyiminizi yazın</label>
      <Textarea id={field} rows={3} maxLength={1000} value={text} placeholder="Deneyiminizi yazın"
        onChange={event => setText(event.target.value)} className="resize-y bg-white" required />
      {type === "product" && (
        <div className="flex flex-wrap items-center gap-2 text-sm">
          <label className="inline-flex cursor-pointer items-center gap-2 rounded-md p-2 text-[#12603c] hover:bg-white focus-within:ring-2">
            <ImagePlus className="size-4" aria-hidden="true" />
            Fotoğraf ekle
            <input type="file" multiple accept="image/jpeg,image/png,image/webp" className="sr-only" onChange={event => {
              const files = Array.from(event.target.files ?? []);
              const accepted = files.filter(file => ["image/jpeg", "image/png", "image/webp"].includes(file.type) && file.size <= 4 * 1024 * 1024);
              setPhotoError(accepted.length === files.length && files.length <= 5 ? "" : "En fazla 5 adet, 4 MB boyutunda JPG, PNG veya WebP ekleyebilirsiniz.");
              setPhotos(accepted.slice(0, 5));
            }} />
          </label>
          {photos.length > 0 && <span>{photos.length} fotoğraf seçildi</span>}
          {photoError && <p role="status" className="text-destructive">{photoError}</p>}
        </div>
      )}
      {save.isError && <p role="alert" className="text-sm text-destructive">{typeof saveError === "string" ? saveError : "Değerlendirme kaydedilemedi. Tekrar deneyin."}</p>}
      <div className="flex justify-end">
        <Button type="submit" className={`${styles.primary} w-full sm:w-auto`} disabled={!rating || !text.trim() || save.isPending}>
          {save.isPending ? "Gönderiliyor…" : "Yorumu Gönder"}
        </Button>
      </div>
    </form>
  );
}
