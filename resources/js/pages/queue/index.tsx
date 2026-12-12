import { Head, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import {
    ApplicationTable,
    Pagination,
} from '@/components/avco/application-table';
import { PageHeader } from '@/components/avco/page-header';
import { TextTabs } from '@/components/avco/text-tabs';
import { Button } from '@/components/ui/button';
import type { ApplicationRow, Paginated } from '@/types/avco';

type Props = {
    applications: Paginated<ApplicationRow>;
    counts: Record<string, number>;
    waiting: number;
    filters: { status: string | null; search: string };
};

const STATUS_TABS = [
    ['all', 'All'],
    ['submitted', 'Submitted'],
    ['under_review', 'Under review'],
    ['info_requested', 'Info requested'],
    ['approved', 'Approved'],
    ['rejected', 'Rejected'],
    ['withdrawn', 'Withdrawn'],
] as const;

export default function Queue({
    applications,
    counts,
    waiting,
    filters,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [claiming, setClaiming] = useState(false);

    // Debounced search: update the URL 300ms after typing stops.
    useEffect(() => {
        if (search === filters.search) {
            return;
        }
        const timer = window.setTimeout(() => {
            router.get(
                '/queue',
                {
                    status: filters.status ?? undefined,
                    search: search || undefined,
                },
                { preserveState: true, replace: true },
            );
        }, 300);

        return () => window.clearTimeout(timer);
    }, [search, filters.search, filters.status]);

    const tabHref = (key: string) => {
        const params = new URLSearchParams();
        if (key !== 'all') params.set('status', key);
        if (filters.search) params.set('search', filters.search);
        const query = params.toString();

        return query ? `/queue?${query}` : '/queue';
    };

    return (
        <>
            <Head title="Review queue" />
            <main className="avco-enter mx-auto w-full max-w-[1440px] px-4 pt-6 pb-8 sm:px-6 sm:pt-10 sm:pb-12">
                <PageHeader
                    title="Review queue"
                    description={`${waiting} applications are waiting. AI pre-checks each one; inspectors decide.`}
                    action={
                        <Button
                            size="lg"
                            disabled={claiming || waiting === 0}
                            className="avco-btn avco-btn-primary"
                            onClick={() =>
                                router.post(
                                    '/queue/claim-next',
                                    {},
                                    {
                                        onStart: () => setClaiming(true),
                                        onFinish: () => setClaiming(false),
                                    },
                                )
                            }
                        >
                            <span className="avco-loading-btn__stack">
                                <span
                                    className={
                                        claiming
                                            ? 'avco-loading-btn__idle avco-loading-btn__idle--hidden'
                                            : 'avco-loading-btn__idle'
                                    }
                                    aria-hidden={claiming}
                                >
                                    Claim next application
                                </span>
                                <span
                                    className={
                                        claiming
                                            ? 'avco-loading-btn__busy'
                                            : 'avco-loading-btn__busy avco-loading-btn__busy--hidden'
                                    }
                                    aria-hidden={!claiming}
                                >
                                    <span className="avco-spinner-ring" />
                                    Claim next application
                                </span>
                            </span>
                        </Button>
                    }
                />

                <div className="mt-8 flex min-w-0 flex-col gap-4 md:flex-row md:flex-wrap md:items-center md:justify-between md:gap-x-6 md:gap-y-3">
                    <TextTabs
                        active={filters.status ?? 'all'}
                        tabs={STATUS_TABS.map(([key, label]) => ({
                            key,
                            label,
                            count: counts[key] ?? 0,
                            href: tabHref(key),
                        }))}
                    />
                    <label className="avco-field-ring flex h-11 min-h-11 w-full items-center gap-2 rounded-lg border border-transparent bg-muted px-3 text-base text-muted-foreground focus-within:border-input focus-within:shadow-[0_0_0_3px_rgba(227,116,99,.25)] md:w-[300px] md:shrink-0 md:text-[14px]">
                        <Search className="size-4" />
                        <input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Search name or reference"
                            className="flex-1 bg-transparent text-foreground outline-none placeholder:text-muted-foreground focus-visible:shadow-none"
                            aria-label="Search name or reference"
                        />
                    </label>
                </div>

                <div className="mt-4">
                    <ApplicationTable
                        rows={applications.data}
                        hrefFor={(row) => `/review/${row.id}`}
                    />
                    <Pagination
                        shown={applications.data.length}
                        total={applications.total}
                        prev={applications.prev_page_url}
                        next={applications.next_page_url}
                    />
                </div>
            </main>
        </>
    );
}
