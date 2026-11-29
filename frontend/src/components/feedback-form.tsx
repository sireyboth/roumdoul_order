"use client";

import { ExternalLink, Star } from "lucide-react";
import { useState } from "react";
import { t } from "@/lib/i18n";
import { sendFeedback } from "@/lib/table-api";
import type { Lang } from "@/lib/types";
import { Alert, Button } from "./ui";

/**
 * Stars and a comment, shown in the "Paid, thank you" sheet on the phone that was at the table.
 * 4-5 stars: offers the restaurant's Google review link. 1-3 stars: stays private (the manager gets it).
 */
export default function FeedbackForm({ token, visitRef, lang }: { token: string; visitRef: string; lang: Lang }) {
  const [rating, setRating] = useState(0);
  const [comment, setComment] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [sent, setSent] = useState<{ rating: number; review_url: string | null } | null>(null);

  async function submit() {
    if (!rating || busy) return;
    setBusy(true);
    setError(null);
    try {
      const result = await sendFeedback(token, { visit_ref: visitRef, rating, comment: comment.trim() || undefined, language: lang });
      setSent(result);
    } catch {
      setError(t("tryAgain", lang));
    } finally {
      setBusy(false);
    }
  }

  if (sent) {
    const happy = sent.rating >= 4;
    return (
      <div className="anim-fade-up flex flex-col items-center gap-3 rounded-3xl bg-[var(--chip)] p-4 text-center">
        <p className="font-bold">{t("rateThanks", lang)}</p>
        {!happy && <p className="text-sm text-[var(--muted)]">{t("rateSorry", lang)}</p>}
        {happy && sent.review_url && (
          <>
            <p className="text-sm text-[var(--muted)]">{t("rateGoogleAsk", lang)}</p>
            <a
              href={sent.review_url}
              target="_blank"
              rel="noopener noreferrer"
              className="flex h-12 items-center gap-2 rounded-2xl bg-[var(--surface)] px-5 font-bold text-[var(--brand)] ring-1 ring-[var(--line)]"
            >
              {t("rateGoogle", lang)} <ExternalLink className="size-4" />
            </a>
          </>
        )}
      </div>
    );
  }

  return (
    <div className="anim-fade-up flex flex-col gap-3 rounded-3xl bg-[var(--chip)] p-4" style={{ "--i": 6 } as React.CSSProperties}>
      <div className="text-center">
        <p className="font-bold">{t("rateTitle", lang)}</p>
        <p className="text-sm text-[var(--muted)]">{t("rateHint", lang)}</p>
      </div>
      <div className="flex justify-center gap-1" role="radiogroup" aria-label={t("rateTitle", lang)}>
        {[1, 2, 3, 4, 5].map((n) => (
          <button
            key={n}
            type="button"
            role="radio"
            aria-checked={rating === n}
            aria-label={`${n} ${t("stars", lang)}`}
            onClick={() => setRating(n)}
            className="grid size-12 place-items-center rounded-full transition active:scale-90"
          >
            <Star
              className={`size-9 transition ${n <= rating ? "fill-[var(--accent)] text-[var(--accent)]" : "text-[var(--line)]"}`}
              strokeWidth={1.8}
            />
          </button>
        ))}
      </div>
      {rating > 0 && (
        <>
          <textarea
            value={comment}
            onChange={(e) => setComment(e.target.value)}
            maxLength={500}
            rows={2}
            placeholder={t("rateComment", lang)}
            aria-label={t("rateComment", lang)}
            className="anim-fade-in w-full resize-none rounded-2xl bg-[var(--surface)] px-4 py-3 text-[15px] ring-1 ring-[var(--line)] outline-none focus:ring-2 focus:ring-[var(--brand)]"
          />
          {error && <Alert>{error}</Alert>}
          <Button loading={busy} onClick={submit} className="h-12">
            {t("rateSend", lang)}
          </Button>
        </>
      )}
    </div>
  );
}
