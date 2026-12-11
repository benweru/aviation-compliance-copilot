import { Head, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Pagination } from '@/components/avco/application-table';
import { PageHeader } from '@/components/avco/page-header';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types/avco';

type Clause = {
    id: number;
    clause_ref: string;
    heading: string | null;
    subheading: string | null;
    part: string | null;
    text: string;
    page: number | null;
};

type Props = {
    clauses: Paginated<Clause>;
    query: string;
    totalClauses: number;
    embeddedClauses: number;
};

export default function Regulations({
    clauses,
    query,
    totalClauses,
    embeddedClauses,
}: Props) {
    const [search, setSearch] = useState(query);

    // Debounced search: update the URL 300ms after typing stops.
    useEffect(() => {
        if (search === query) {
            return;
        }

        const timer = window.setTimeout(() => {
            router.get(
                '/regulations',
                { q: search || undefined },
                { preserveState: true, replace: true },
            );
        }, 300);

        return () => window.clearTimeout(timer);
    }, [search, query]);

    const total = query ? clauses.data.length : clauses.total;

    return (
        <>
            <Head title="Regulations" />
            <main className="px-12 pt-10 pb-12">
                <PageHeader
                    title="Regulations"
                    description={`Civil Aviation (Personnel Licensing) Regulations, 2018 · Legal Notice No. 95 · ${totalClauses} clauses`}
                />

                <label className="mt-8 flex h-10 w-full max-w-[520px] items-center gap-2 rounded-lg bg-muted px-3 text-[14px] text-muted-foreground focus-within:shadow-[0_0_0_3px_rgba(227,116,99,.25)]">
                    <Search className="size-4 shrink-0" />
                    <input
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder="Search clauses, e.g. medical certificate validity"
                        className="min-w-0 flex-1 bg-transparent text-foreground outline-none placeholder:text-muted-foreground focus-visible:shadow-none"
                        aria-label="Search clauses, e.g. medical certificate validity"
                    />
                </label>

                <p className="mt-3 text-[13px] text-muted-foreground">
                    {embeddedClauses > 0
                        ? 'Hybrid search: keywords plus meaning (pgvector)'
                        : 'Keyword search (full-text)'}
                </p>

                {query && (
                    <p className="mt-6 text-[15px]">
                        {clauses.data.length} results for “{query}”, best match
                        first
                    </p>
                )}

                <div className={query ? 'mt-2' : 'mt-6'}>
                    {clauses.data.length === 0 ? (
                        <p className="py-16 text-center text-muted-foreground">
                            Nothing here yet.
                        </p>
                    ) : (
                        clauses.data.map((clause) => (
                            <ClauseRow key={clause.id} clause={clause} />
                        ))
                    )}
                    <Pagination
                        shown={clauses.data.length}
                        total={total}
                        prev={clauses.prev_page_url}
                        next={clauses.next_page_url}
                    />
                </div>
            </main>
        </>
    );
}

function ClauseRow({ clause }: { clause: Clause }) {
    const [open, setOpen] = useState(false);
    const place = [clause.subheading, clause.part].filter(Boolean).join(' · ');

    return (
        <article className="border-b border-[#EDEEF1] py-5 text-[15px] leading-6 last:border-b-0">
            <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                <span className="font-mono text-[13px] text-primary">
                    {clause.clause_ref}
                </span>
                {clause.heading && (
                    <span className="font-medium">{clause.heading}</span>
                )}
                {place && (
                    <span className="text-[13px] text-muted-foreground">
                        {place}
                    </span>
                )}
                {clause.page != null && (
                    <span className="ml-auto text-[13px] text-muted-foreground">
                        p. {clause.page}
                    </span>
                )}
            </div>
            <p className={cn('mt-2', !open && 'line-clamp-3')}>{clause.text}</p>
            <button
                type="button"
                onClick={() => setOpen((value) => !value)}
                className="mt-2 text-[13px] text-muted-foreground hover:text-foreground"
            >
                {open ? 'Show less' : 'Show full clause'}
            </button>
        </article>
    );
}
