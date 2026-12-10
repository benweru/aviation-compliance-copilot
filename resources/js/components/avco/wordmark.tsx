import { cn } from '@/lib/utils';

/** "Av" in Seabury navy, "Co" in dark coral. */
export function Wordmark({ className }: { className?: string }) {
    return (
        <span
            className={cn(
                'text-[20px] leading-none font-semibold tracking-[-0.03em]',
                className,
            )}
        >
            <span className="text-primary">Av</span>
            <span className="text-coral-ink">Co</span>
        </span>
    );
}
