"use client";

import { Star } from "lucide-react";
import { useState } from "react";
import { Stars } from "@/components/office/badges";
import { useOffice, useOfficeData } from "@/components/office/context";
import { DataTable, FilterBar, FilterSelect, Locked, PageHeader, Stat, StatGrid, useDebounced } from "@/components/office/kit";
import { dateTime, query, type Paged } from "@/lib/office";

type Row = { id: number; rating: number; comment: string | null; table: string | null; bill: number | null; branch: string | null; created_at: string };
type Stats = { average: number | null; change: number | null; count: number; low: number; all_time: number | null };

export default function FeedbackPage() {
  const { ctx } = useOffice();
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState("");
  const [rating, setRating] = useState("");
  const [branch, setBranch] = useState("");
  const q = useDebounced(search);
  const list = useOfficeData<Paged<Row, { stats: Stats }>>(`feedback${query({ page, search: q, rating, branch })}`);
  const s = list.data?.stats;

  return (
    <>
      <PageHeader icon={Star} title="Guest feedback" description="Stars and comments guests leave after paying. Unhappy ratings (1–3 stars) also go to your Telegram." />
      <Locked feature="feedback">Guests are not asked for ratings on your plan. Ratings already received stay readable here.</Locked>
      {s && (
        <StatGrid>
          <Stat
            label="Average, last 7 days"
            value={s.average === null ? "—" : `${s.average.toFixed(1)} ★`}
            sub={s.change === null ? "No ratings the week before" : s.change > 0 ? `Up ${s.change} from the week before` : s.change < 0 ? `Down ${Math.abs(s.change)} from the week before` : "Same as the week before"}
            subTone={s.change === null || s.change === 0 ? undefined : s.change > 0 ? "success" : "danger"}
          />
          <Stat label="Ratings, last 7 days" value={s.count} />
          <Stat label="Unhappy guests (1–3 ★)" value={s.low} tone={s.low ? "danger" : "success"} sub={s.low ? "Read their comments below" : "None this week"} />
          <Stat label="Average, all time" value={s.all_time === null ? "—" : `${s.all_time.toFixed(1)} ★`} />
        </StatGrid>
      )}
      <FilterBar search={search} onSearch={(v) => { setSearch(v); setPage(1); }} placeholder="Search comments">
        <FilterSelect label="Stars" value={rating} onChange={(v) => { setRating(v); setPage(1); }} options={[{ value: "", label: "All ratings" }, { value: "low", label: "1–3 stars (unhappy)" }, { value: "high", label: "4–5 stars (happy)" }]} />
        {ctx.branches.length > 1 && <FilterSelect label="Branch" value={branch} onChange={(v) => { setBranch(v); setPage(1); }} options={[{ value: "", label: "All branches" }, ...ctx.branches.map((b) => ({ value: b.id, label: b.name }))]} />}
      </FilterBar>
      <DataTable
        rows={list.data?.rows}
        loading={list.loading}
        error={list.error}
        onRetry={list.reload}
        rowKey={(r) => r.id}
        empty={{ icon: Star, title: "No feedback yet", text: "After paying, guests who ordered on their phone are asked for stars and a comment. Their answers show here." }}
        page={list.data?.page}
        pages={list.data?.pages}
        total={list.data?.total}
        onPage={setPage}
        columns={[
          { key: "w", label: "When", render: (r) => <span className="whitespace-nowrap">{dateTime(r.created_at, ctx.company.timezone)}</span> },
          { key: "s", label: "Stars", render: (r) => <Stars rating={r.rating} /> },
          { key: "c", label: "Comment", className: "max-w-md", render: (r) => (r.comment ? <span className="line-clamp-3">{r.comment}</span> : <span className="text-[var(--muted)]">No comment</span>) },
          { key: "t", label: "Table", from: "md", render: (r) => r.table ?? "—" },
          { key: "b", label: "Bill", from: "lg", render: (r) => (r.bill ? `#${r.bill}` : "—") },
          { key: "br", label: "Branch", from: "lg", render: (r) => r.branch },
        ]}
      />
    </>
  );
}
