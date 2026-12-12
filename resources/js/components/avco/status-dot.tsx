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

/** Status capsule: tinted background, inset ring, and status dot. */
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
        <span
            className={cn(
                'avco-status-pill',
                `avco-status-pill--${status}`,
                className,
            )}
        >
            <span
                className="avco-status-pill__dot"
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
        <span className={cn('avco-status-pill', `avco-status-pill--${status}`)}>
            <span
                className="avco-status-pill__dot"
                style={{ background: STATUS_COLOURS[status] }}
            />
            {label}
        </span>
    );
}
