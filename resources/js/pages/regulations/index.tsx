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

type PartOption = {
    part: string;
    count: number;
};

type Props = {
    clauses: Paginated<Clause>;
    query: string;
    part: string | null;
    jump: string | null;
    parts: PartOption[];
    totalClauses: number;
    embeddedClauses: number;
};

export default function Regulations({
    clauses,
    query,
    part,
    jump,
    parts,
    totalClauses,
    embeddedClauses,
}: Props) {
    const [search, setSearch] = useState(query);
    const [jumpValue, setJumpValue] = useState(jump ?? '');

    function browseParams(overrides: Record<string, string | undefined> = {}) {
        const params: Record<string, string | undefined> = {
            part: part ?? undefined,
            jump: (overrides.jump ?? jumpValue) || undefined,
            ...overrides,
        };
        if ('part' in overrides) {
            params.part = overrides.part;
        }

        return Object.fromEntries(
            Object.entries(params).filter(([, value]) => value),
        );
    }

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

                <div className="sticky top-0 z-10 -mx-12 mt-8 border-b border-border bg-background/90 px-12 py-4 backdrop-blur-sm">
                    <div className="flex flex-wrap items-center gap-3">
                        <div className="grid gap-1">
                            <label
                                htmlFor="reg-part"
                                className="text-[12px] font-medium text-muted-foreground"
                            >
                                Part
                            </label>
                            <select
                                id="reg-part"
                                value={part ?? ''}
                                onChange={(event) => {
                                    router.get(
                                        '/regulations',
                                        browseParams({
                                            part:
                                                event.target.value || undefined,
                                        }),
                                        { preserveState: true, replace: true },
                                    );
                                }}
                                className="h-10 min-w-[10rem] rounded-lg border border-input bg-background px-3 text-[14px]"
                            >
                                <option value="">All parts</option>
                                {parts.map((item) => (
                                    <option key={item.part} value={item.part}>
                                        {item.part} ({item.count})
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div className="grid gap-1">
                            <label
                                htmlFor="reg-jump"
                                className="text-[12px] font-medium text-muted-foreground"
                            >
                                Jump
                            </label>
                            <input
                                id="reg-jump"
                                value={jumpValue}
                                onChange={(event) =>
                                    setJumpValue(event.target.value)
                                }
                                onKeyDown={(event) => {
                                    if (event.key === 'Enter') {
                                        event.preventDefault();
                                        router.get(
                                            '/regulations',
                                            browseParams(),
                                            {
                                                preserveState: true,
                                                replace: true,
                                            },
                                        );
                                    }
                                }}
                                placeholder="Jump to e.g. 61.103"
                                className="h-10 w-44 rounded-lg border border-input bg-background px-3 text-[14px]"
                            />
                        </div>

                        {(part || jump) && (
                            <button
                                type="button"
                                onClick={() => {
                                    setJumpValue('');
                                    router.get(
                                        '/regulations',
                                        {},
                                        {
                                            preserveState: true,
                                            replace: true,
                                        },
                                    );
                                }}
                                className="mt-5 h-10 rounded-lg border border-input px-3 text-[14px]"
                            >
                                Clear
                            </button>
                        )}

                        <label className="mt-5 flex h-10 min-w-[280px] flex-1 items-center gap-2 rounded-lg bg-muted px-3 text-[14px] text-muted-foreground focus-within:shadow-[0_0_0_3px_rgba(227,116,99,.25)]">
                            <Search className="size-4 shrink-0" />
                            <input
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="Search clauses, e.g. medical certificate validity"
                                className="min-w-0 flex-1 bg-transparent text-foreground outline-none"
                                aria-label="Search clauses"
                            />
                        </label>
                    </div>
                </div>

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
