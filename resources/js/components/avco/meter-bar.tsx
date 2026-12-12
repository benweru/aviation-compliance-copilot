import { useEffect, useState } from 'react';
import { cn } from '@/lib/utils';

/** Colour for a 0–1 score: calm green when strong, amber / red as it slips. */
export function scoreColour(value: number): string {
    if (value >= 0.95) return '#166534';
    if (value >= 0.8) return '#92400E';

    return '#B42318';
}

/** Thin horizontal progress bar that grows from zero on mount (no motion if reduced). */
export function MeterBar({
    value,
    label,
    className,
}: {
    value: number;
    label: string;
    className?: string;
}) {
    const [shown, setShown] = useState(false);
    useEffect(() => {
        const frame = window.requestAnimationFrame(() => setShown(true));

        return () => window.cancelAnimationFrame(frame);
    }, []);
    const pct = Math.max(0, Math.min(1, value)) * 100;

    return (
        <div
            role="meter"
            aria-label={label}
            aria-valuemin={0}
            aria-valuemax={100}
            aria-valuenow={Math.round(pct)}
            className={cn(
                'h-1.5 w-full overflow-hidden rounded-full bg-black/10',
                className,
            )}
        >
            <div
                className="h-full rounded-full transition-[width] duration-500 ease-out motion-reduce:transition-none"
                style={{
                    width: shown ? `${pct}%` : '0%',
                    background: scoreColour(value),
                }}
            />
        </div>
    );
}
