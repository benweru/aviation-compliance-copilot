import { formatHours } from '@/lib/format';
import type { HourBar } from '@/types/avco';

const GREEN = '#166534';
const AMBER = '#92400E';
const RED = '#B42318';

type Verdict = 'ok' | 'mismatch' | 'below' | 'unknown';

function verdict(bar: HourBar): Verdict {
    if (bar.extracted === null) return 'unknown';
    if (bar.extracted < bar.minimum) return 'below';
    if (bar.declared !== null && Math.abs(bar.extracted - bar.declared) > 0.5)
        return 'mismatch';

    return 'ok';
}

const COLOUR: Record<Verdict, string> = {
    ok: GREEN,
    mismatch: AMBER,
    below: RED,
    unknown: '#8A93A1',
};

const NOTE: Record<Verdict, string> = {
    ok: 'Meets minimum, matches declaration',
    mismatch: 'Declared hours do not match the logbook',
    below: 'Below KCAA minimum',
    unknown: 'Not extracted',
};

/** Logbook hours vs applicant declaration vs KCAA PPL(A) minimums. */
export function HoursThresholdBars({ bars }: { bars: HourBar[] }) {
    return (
        <section
            aria-label="Flight hours against KCAA minimums"
            className="mb-6 rounded-xl bg-muted px-4 py-4 sm:px-5"
        >
            <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <h2 className="text-[14px] leading-5 font-semibold">
                    Flight hours vs KCAA minimums
                </h2>
                <Legend />
            </div>
            <div className="mt-4 space-y-5">
                {bars.map((bar) => (
                    <Bar key={bar.key} bar={bar} />
                ))}
            </div>
        </section>
    );
}

function Legend() {
    return (
        <p className="flex flex-wrap items-center gap-x-3 gap-y-1 text-[12px] leading-4 text-muted-foreground">
            <span className="inline-flex items-center gap-1">
                <span
                    className="h-2 w-3 rounded-sm"
                    style={{ background: GREEN }}
                />
                Logbook
            </span>
            <span className="inline-flex items-center gap-1">
                <span className="size-2 rotate-45 border border-foreground bg-white" />
                Declared
            </span>
            <span className="inline-flex items-center gap-1">
                <span className="h-3 w-0.5 bg-foreground" />
                Minimum
            </span>
        </p>
    );
}

function Bar({ bar }: { bar: HourBar }) {
    const v = verdict(bar);
    const colour = COLOUR[v];
    const scaleMax =
        Math.max(bar.minimum * 1.25, bar.extracted ?? 0, bar.declared ?? 0) *
        1.05;
    const pos = (n: number) => `${Math.min(100, (n / scaleMax) * 100)}%`;
    const readout = [
        bar.extracted === null
            ? 'Not extracted'
            : `${formatHours(bar.extracted)} logbook`,
        bar.declared === null
            ? 'not declared'
            : `${formatHours(bar.declared)} declared`,
        `${formatHours(bar.minimum)} min`,
    ].join(' · ');

    return (
        <div role="img" aria-label={`${bar.label}: ${readout}. ${NOTE[v]}.`}>
            <div className="flex items-baseline justify-between gap-3 text-[13px] leading-5">
                <span className="font-medium">{bar.label}</span>
                <span className="font-medium" style={{ color: colour }}>
                    {NOTE[v]}
                </span>
            </div>
            <div className="relative mt-7 h-3 rounded-full bg-black/10">
                {bar.extracted !== null && (
                    <div
                        className="h-full rounded-full transition-[width] duration-500 motion-reduce:transition-none"
                        style={{
                            width: pos(bar.extracted),
                            background: colour,
                        }}
                    />
                )}
                <div
                    className="absolute -top-1.5 h-6 w-0.5 bg-foreground"
                    style={{ left: pos(bar.minimum) }}
                />
                <span
                    className="absolute -top-5 -translate-x-1/2 text-[11px] leading-4 whitespace-nowrap text-muted-foreground"
                    style={{ left: pos(bar.minimum) }}
                >
                    {bar.minimum}h min
                </span>
                {bar.declared !== null && (
                    <span
                        className="absolute top-1/2 size-3.5 -translate-x-1/2 -translate-y-1/2 rotate-45 border-2 border-foreground bg-white"
                        style={{ left: pos(bar.declared) }}
                        title={`Declared ${formatHours(bar.declared)}`}
                    />
                )}
            </div>
            <p className="mt-2 text-[12px] leading-4 text-muted-foreground tabular-nums">
                {readout}
            </p>
        </div>
    );
}
