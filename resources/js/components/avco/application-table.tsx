import { router } from '@inertiajs/react';
import type { CSSProperties } from 'react';
import { InitialsAvatar } from '@/components/avco/initials-avatar';
import { StatusDot } from '@/components/avco/status-dot';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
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
        <div className="w-full overflow-x-auto">
            <table className="w-full min-w-[880px] text-[14px] leading-5 whitespace-nowrap [&_td]:pr-6 [&_th]:pr-6">
                <thead>
                    <tr className="h-10 text-left text-[13px] text-muted-foreground">
                        <th className="w-[16%] pl-4 font-normal">Reference</th>
                        <th className="font-normal">Applicant</th>
                        <th className="w-[12%] font-normal">Licence type</th>
                        {showFlags && (
                            <th className="w-[10%] font-normal">Flags</th>
                        )}
                        <th className="w-[14%] font-normal">Waiting</th>
                        <th className="w-[14%] font-normal">Status</th>
                        <th className="w-16" />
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
                                    'avco-table-row avco-table-row--enter h-[52px] cursor-pointer',
                                    i % 2 === 0 && 'bg-muted',
                                )}
                                style={
                                    {
                                        '--avco-row-i': i,
                                    } as CSSProperties
                                }
                            >
                                <td className="rounded-l-lg pl-4 font-mono text-[13px] whitespace-nowrap">
                                    <a
                                        href={hrefFor(row)}
                                        onClick={(e) => e.preventDefault()}
                                        className="focus-visible:rounded"
                                    >
                                        {row.reference}
                                    </a>
                                </td>
                                <td
                                    className="max-w-[320px] truncate font-medium"
                                    title={row.applicant}
                                >
                                    {row.applicant}
                                </td>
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
                                                {row.flags > 1
                                                    ? 'flags'
                                                    : 'flag'}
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
                                    <InspectorTooltip
                                        inspector={row.inspector}
                                    />
                                </td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}

function InspectorTooltip({
    inspector,
}: {
    inspector: ApplicationRow['inspector'];
}) {
    const label = inspector?.name ?? 'Unassigned';

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <span
                    tabIndex={0}
                    title={label}
                    aria-label={label}
                    className="inline-flex rounded-full outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    onClick={(event) => event.stopPropagation()}
                >
                    {inspector ? (
                        <InitialsAvatar initials={inspector.initials} />
                    ) : (
                        <span className="flex size-7 items-center justify-center rounded-full border border-[#E3E6EB] bg-white text-[11px] text-muted-foreground">
                            —
                        </span>
                    )}
                </span>
            </TooltipTrigger>
            <TooltipContent className="avco-tooltip-content">
                {label}
            </TooltipContent>
        </Tooltip>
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
                    className={cn(
                        'avco-btn rounded-sm px-1',
                        prev && 'font-medium text-foreground',
                    )}
                >
                    Previous
                </button>
                <button
                    type="button"
                    disabled={!next}
                    onClick={() =>
                        next && router.visit(next, { preserveScroll: true })
                    }
                    className={cn(
                        'avco-btn rounded-sm px-1',
                        next && 'font-medium text-foreground',
                    )}
                >
                    Next
                </button>
            </span>
        </div>
    );
}
