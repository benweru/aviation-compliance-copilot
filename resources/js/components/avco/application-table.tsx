import { router } from '@inertiajs/react';
import { InitialsAvatar } from '@/components/avco/initials-avatar';
import { StatusDot } from '@/components/avco/status-dot';
import { cn } from '@/lib/utils';
import type { ApplicationRow } from '@/types/avco';

/** Queue-style table: no borders, zebra rows, 52px rows, whole row clickable. */
export function ApplicationTable({
    rows,
    hrefFor,
    showFlags = true,
}: {
    rows: ApplicationRow[];
    hrefFor: (row: ApplicationRow) => string;
    showFlags?: boolean;
}) {
    if (rows.length === 0) {
        return (
            <p className="py-16 text-center text-muted-foreground">
                Nothing here yet.
            </p>
        );
    }

    return (
        <table className="w-full text-[14px] leading-5">
            <thead>
                <tr className="h-10 text-left text-[13px] text-muted-foreground">
                    <th className="w-[190px] pl-4 font-normal">Reference</th>
                    <th className="font-normal">Applicant</th>
                    <th className="w-[140px] font-normal">Licence type</th>
                    {showFlags && (
                        <th className="w-[120px] font-normal">Flags</th>
                    )}
                    <th className="w-[160px] font-normal">Waiting</th>
                    <th className="w-[170px] font-normal">Status</th>
                    <th className="w-14" />
                </tr>
            </thead>
            <tbody>
                {rows.map((row, i) => {
                    const overdue =
                        !row.closed && row.days_waiting > row.sla_days;

                    return (
                        <tr
                            key={row.id}
                            onClick={() => router.visit(hrefFor(row))}
                            className={cn(
                                'h-[52px] cursor-pointer transition-colors hover:bg-accent',
                                i % 2 === 0 && 'bg-muted',
                            )}
                        >
                            <td className="rounded-l-lg pl-4 font-mono text-[13px]">
                                <a
                                    href={hrefFor(row)}
                                    onClick={(e) => e.preventDefault()}
                                    className="focus-visible:rounded"
                                >
                                    {row.reference}
                                </a>
                            </td>
                            <td className="font-medium">{row.applicant}</td>
                            <td>{row.licence_type}</td>
                            {showFlags && (
                                <td>
                                    {row.flags > 0 ? (
                                        <span
                                            className={cn(
                                                row.flags > 1 &&
                                                    'text-destructive',
                                            )}
                                        >
                                            {row.flags}{' '}
                                            {row.flags > 1 ? 'flags' : 'flag'}
                                        </span>
                                    ) : (
                                        <span className="text-muted-foreground">
                                            None
                                        </span>
                                    )}
                                </td>
                            )}
                            <td>
                                {row.closed ? (
                                    <span className="text-muted-foreground">
                                        Closed
                                    </span>
                                ) : overdue ? (
                                    <span className="text-destructive">
                                        {row.days_waiting} days, overdue
                                    </span>
                                ) : (
                                    `${row.days_waiting} of ${row.sla_days} days`
                                )}
                            </td>
                            <td>
                                <StatusDot
                                    status={row.status}
                                    label={row.status_label}
                                />
                            </td>
                            <td className="rounded-r-lg">
                                {row.inspector && (
                                    <InitialsAvatar
                                        initials={row.inspector.initials}
                                        title={row.inspector.name}
                                    />
                                )}
                            </td>
                        </tr>
                    );
                })}
            </tbody>
        </table>
    );
}

export function Pagination({
    shown,
    total,
    prev,
    next,
}: {
    shown: number;
    total: number;
    prev: string | null;
    next: string | null;
}) {
    return (
        <div className="mt-4 flex items-center justify-between pl-4 text-[14px] text-muted-foreground">
            <span>
                Showing {shown} of {total}
            </span>
            <span className="flex gap-6">
                <button
                    type="button"
                    disabled={!prev}
                    onClick={() =>
                        prev && router.visit(prev, { preserveScroll: true })
                    }
                    className={cn(prev && 'font-medium text-foreground')}
                >
                    Previous
                </button>
                <button
                    type="button"
                    disabled={!next}
                    onClick={() =>
                        next && router.visit(next, { preserveScroll: true })
                    }
                    className={cn(next && 'font-medium text-foreground')}
                >
                    Next
                </button>
            </span>
        </div>
    );
}
