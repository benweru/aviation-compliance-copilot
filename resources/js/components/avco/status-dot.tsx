import { cn } from '@/lib/utils';
import type { ApplicationStatus } from '@/types/avco';

export const STATUS_COLOURS: Record<ApplicationStatus, string> = {
    submitted: '#8A93A1',
    under_review: '#194271',
    info_requested: '#92400E',
    approved: '#166534',
    rejected: '#B42318',
    withdrawn: '#6B7280',
};

/** Status shown as a small coloured dot plus text (no pill). */
export function StatusDot({
    status,
    label,
    className,
}: {
    status: ApplicationStatus;
    label: string;
    className?: string;
}) {
    return (
        <span className={cn('inline-flex items-center gap-2', className)}>
            <span
                className="size-2 shrink-0 rounded-full"
                style={{ background: STATUS_COLOURS[status] }}
            />
            {label}
        </span>
    );
}

/** The one badge in the app: the status pill in the review header. */
export function StatusPill({
    status,
    label,
}: {
    status: ApplicationStatus;
    label: string;
}) {
    return (
        <span className="inline-flex h-7 items-center gap-2 rounded-full bg-[#EEF2F8] px-3 text-[13px] font-medium text-primary">
            <span
                className="size-1.5 rounded-full"
                style={{ background: STATUS_COLOURS[status] }}
            />
            {label}
        </span>
    );
}
