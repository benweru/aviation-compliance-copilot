import { formatHours } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { LogbookSummary } from '@/types/avco';

export function LogbookPane({ logbook }: { logbook: LogbookSummary }) {
    if (!logbook) {
        return (
            <p className="text-muted-foreground">No logbook was uploaded.</p>
        );
    }

    const total = logbook.total_hours;
    const shortBy = total === null ? null : logbook.minimum_hours - total;
    const difference =
        total === null ? null : Math.abs(total - logbook.declared_hours);

    return (
        <div>
            <h2 className="text-[18px] leading-7 font-semibold">
                Logbook cross-check
            </h2>
            <p className="text-[14px] leading-5 text-muted-foreground">
                Summary page · totals carried forward
            </p>
            <div className="mt-6 grid max-w-[520px] grid-cols-2 gap-x-12 gap-y-8">
                <Stat
                    label="Pilot in command"
                    value={formatHours(logbook.pic_hours)}
                />
                <Stat label="Solo" value={formatHours(logbook.solo_hours)} />
                <Stat
                    label="Solo cross-country"
                    value={formatHours(logbook.cross_country_hours)}
                />
                <Stat
                    label="Logged total"
                    value={formatHours(logbook.total_hours)}
                    alert={logbook.below_minimum}
                />
                <Stat
                    label="Declared"
                    value={formatHours(logbook.declared_hours)}
                    alert={logbook.mismatch}
                />
            </div>
            <p className="mt-8 text-[15px] leading-6">
                {logbook.below_minimum && shortBy !== null ? (
                    <>
                        The logbook is{' '}
                        <b className="font-medium">
                            {formatHours(shortBy)} short
                        </b>{' '}
                        of the {formatHours(logbook.minimum_hours)} needed for
                        PPL(A).
                    </>
                ) : logbook.mismatch && difference !== null ? (
                    <>
                        Declared hours differ from the logbook by{' '}
                        <b className="font-medium">{formatHours(difference)}</b>
                        .
                    </>
                ) : (
                    'Logbook totals match the declaration and meet the PPL(A) minimum.'
                )}
            </p>
        </div>
    );
}

function Stat({
    label,
    value,
    alert = false,
}: {
    label: string;
    value: string;
    alert?: boolean;
}) {
    return (
        <div>
            <div className="text-[13px] leading-5 text-muted-foreground">
                {label}
            </div>
            <div
                className={cn(
                    'text-[24px] leading-8 font-semibold',
                    alert && 'text-destructive',
                )}
            >
                {value}
            </div>
        </div>
    );
}
