import { Link } from '@inertiajs/react';
import { STATUS_COLOURS } from '@/components/avco/status-dot';
import type { ApplicationStatus } from '@/types/avco';

export type Sla = {
    sla_days: number;
    open: number;
    within: number;
    approaching: number;
    overdue: number;
};

const STAGES: [ApplicationStatus, string][] = [
    ['submitted', 'Submitted'],
    ['under_review', 'Under review'],
    ['info_requested', 'Info requested'],
    ['approved', 'Approved'],
    ['rejected', 'Rejected'],
];

const SLA_BUCKETS = [
    ['within', 'Within SLA', '#166534'],
    ['approaching', 'Approaching', '#92400E'],
    ['overdue', 'Overdue', '#B42318'],
] as const;

export function QueuePipeline({
    counts,
    sla,
    hrefFor,
}: {
    counts: Record<string, number>;
    sla: Sla;
    hrefFor: (status: string) => string;
}) {
    const total = STAGES.reduce((sum, [key]) => sum + (counts[key] ?? 0), 0);

    return (
        <section
            aria-label="Queue pipeline and SLA"
            className="mt-6 grid gap-4 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]"
        >
            <div className="min-w-0 rounded-xl bg-muted px-4 py-4 sm:px-5">
                <h2 className="text-[14px] leading-5 font-semibold">
                    Pipeline{' '}
                    <span className="font-normal text-muted-foreground">
                        · {total} applications
                    </span>
                </h2>
                <div
                    className="mt-3 flex h-3 w-full gap-0.5 overflow-hidden rounded-full bg-black/10"
                    role="img"
                    aria-label={STAGES.map(
                        ([key, label]) => `${label} ${counts[key] ?? 0}`,
                    ).join(', ')}
                >
                    {STAGES.map(([key, label]) =>
                        (counts[key] ?? 0) > 0 ? (
                            <Link
                                key={key}
                                href={hrefFor(key)}
                                title={`${label}: ${counts[key]}`}
                                className="h-full transition-[flex-grow] duration-500 first:rounded-l-full last:rounded-r-full hover:opacity-80 motion-reduce:transition-none"
                                style={{
                                    flexGrow: counts[key],
                                    flexBasis: 0,
                                    background: STATUS_COLOURS[key],
                                }}
                            />
                        ) : null,
                    )}
                </div>
                <ul className="mt-3 flex flex-wrap gap-x-4 gap-y-2">
                    {STAGES.map(([key, label]) => (
                        <li key={key}>
                            <Link
                                href={hrefFor(key)}
                                className="inline-flex min-h-6 items-center gap-1.5 text-[13px] leading-5 text-muted-foreground hover:text-foreground"
                            >
                                <span
                                    className="size-2 rounded-full"
                                    style={{ background: STATUS_COLOURS[key] }}
                                />
                                {label}
                                <span className="font-medium text-foreground tabular-nums">
                                    {counts[key] ?? 0}
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            </div>

            <div className="min-w-0 rounded-xl bg-muted px-4 py-4 sm:px-5">
                <h2 className="text-[14px] leading-5 font-semibold">
                    {sla.sla_days}-day SLA{' '}
                    <span className="font-normal text-muted-foreground">
                        · {sla.open} open {sla.open === 1 ? 'file' : 'files'}
                    </span>
                </h2>
                <div
                    className="mt-3 flex h-3 w-full gap-0.5 overflow-hidden rounded-full bg-black/10"
                    role="img"
                    aria-label={SLA_BUCKETS.map(
                        ([key, label]) => `${label} ${sla[key]}`,
                    ).join(', ')}
                >
                    {SLA_BUCKETS.map(([key, , colour]) =>
                        sla[key] > 0 ? (
                            <div
                                key={key}
                                className="h-full transition-[flex-grow] duration-500 first:rounded-l-full last:rounded-r-full motion-reduce:transition-none"
                                style={{
                                    flexGrow: sla[key],
                                    flexBasis: 0,
                                    background: colour,
                                }}
                            />
                        ) : null,
                    )}
                </div>
                <ul className="mt-3 flex flex-wrap gap-x-4 gap-y-2 text-[13px] leading-5 text-muted-foreground">
                    {SLA_BUCKETS.map(([key, label, colour]) => (
                        <li
                            key={key}
                            className="inline-flex items-center gap-1.5"
                        >
                            <span
                                className="size-2 rounded-full"
                                style={{ background: colour }}
                            />
                            {label}
                            <span className="font-medium text-foreground tabular-nums">
                                {sla[key]}
                            </span>
                        </li>
                    ))}
                </ul>
                <p className="mt-2 text-[12px] leading-4 text-muted-foreground">
                    Approaching = day {Math.ceil(sla.sla_days * 0.7)}+ · Overdue
                    = more than {sla.sla_days} days since submission.
                </p>
            </div>
        </section>
    );
}
