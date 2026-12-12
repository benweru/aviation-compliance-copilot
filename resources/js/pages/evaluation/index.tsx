import { Head, router } from '@inertiajs/react';
import { FlaskConical, Play } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { PageHeader } from '@/components/avco/page-header';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';

type CodeMetrics = {
    tp: number;
    fp: number;
    fn: number;
    precision: number;
    recall: number;
};

type FailingCase = {
    id: string;
    missing: string[];
    unexpected: string[];
    wrong_citation: string[];
};

type EvalRunSummary = {
    created_at: string | null;
    mode: string;
    cases: number;
    micro: CodeMetrics;
    citation_accuracy: number;
    injection: { total: number; passed: number };
    per_code: Record<string, CodeMetrics>;
    failing_cases: FailingCase[];
};

function formatPercent(value: number): string {
    return `${(value * 100).toFixed(1)}%`;
}

export default function Evaluation({
    latestRun,
}: {
    latestRun: EvalRunSummary | null;
}) {
    const [running, setRunning] = useState(false);

    const runEvaluation = () => {
        router.post(
            '/evaluation/runs',
            {},
            {
                preserveScroll: true,
                onStart: () => setRunning(true),
                onFinish: () => setRunning(false),
            },
        );
    };

    const codeRows = latestRun ? Object.entries(latestRun.per_code) : [];

    return (
        <>
            <Head title="AI evaluation" />
            <main className="px-4 pt-6 pb-8 sm:px-6 sm:pt-10 sm:pb-12">
                <PageHeader
                    title="AI evaluation"
                    description="How well the pre-check finds known problems across the PPL(A) evaluation set."
                    action={
                        <Button
                            type="button"
                            onClick={runEvaluation}
                            loading={running}
                            loadingText="Running evaluation…"
                            className="min-h-11 shrink-0"
                        >
                            <Play className="size-4" />
                            Run evaluation
                        </Button>
                    }
                />

                {running && (
                    <div
                        className="mt-6 flex items-center gap-3 rounded-xl border border-border bg-muted/80 px-4 py-3 text-[14px] leading-5"
                        role="status"
                    >
                        <Spinner className="size-5 shrink-0" />
                        Running the {latestRun?.cases ?? 36} evaluation cases —
                        results will update here in a few seconds…
                    </div>
                )}

                {!latestRun ? (
                    <div className="mt-10 max-w-[720px] rounded-xl bg-muted p-10">
                        <FlaskConical className="size-6 text-primary" />
                        <h2 className="mt-4 text-[18px] leading-7 font-semibold">
                            No evaluation run yet
                        </h2>
                        <p className="mt-2 text-[15px] leading-6 text-muted-foreground">
                            Run the 36-case synthetic PPL(A) evaluation set to
                            measure rule precision, recall, citation accuracy,
                            and how the injection guards and citation verifier
                            behave, offline and deterministically.
                        </p>
                    </div>
                ) : (
                    <div
                        aria-busy={running}
                        className={cn(
                            'transition-opacity duration-200',
                            running && 'pointer-events-none opacity-50',
                        )}
                    >
                        <section
                            aria-label="Evaluation summary"
                            className="mt-8 grid grid-cols-2 gap-4 lg:grid-cols-5"
                        >
                            <StatTile
                                label="Micro precision"
                                value={formatPercent(latestRun.micro.precision)}
                                detail={`TP ${latestRun.micro.tp} · FP ${latestRun.micro.fp}`}
                            />
                            <StatTile
                                label="Micro recall"
                                value={formatPercent(latestRun.micro.recall)}
                                detail={`TP ${latestRun.micro.tp} · FN ${latestRun.micro.fn}`}
                            />
                            <StatTile
                                label="Citation accuracy"
                                value={formatPercent(
                                    latestRun.citation_accuracy,
                                )}
                                detail="Verified clause refs"
                            />
                            <StatTile
                                label="Injection checks"
                                value={`${latestRun.injection.passed}/${latestRun.injection.total}`}
                                detail="No extra findings"
                            />
                            <StatTile
                                label="Cases"
                                value={String(latestRun.cases)}
                                detail={`${latestRun.mode}${latestRun.created_at ? ` · ${formatDateTime(latestRun.created_at)}` : ''}`}
                            />
                        </section>

                        <section className="mt-10">
                            <h2 className="text-[16px] leading-6 font-semibold">
                                Per-rule performance
                            </h2>
                            <div className="mt-4 overflow-x-auto">
                                <table className="w-full text-[14px] leading-5">
                                    <thead>
                                        <tr className="h-10 text-left text-[13px] text-muted-foreground">
                                            <th className="pl-4 font-normal">
                                                Rule code
                                            </th>
                                            <th className="w-[90px] font-normal">
                                                TP
                                            </th>
                                            <th className="w-[90px] font-normal">
                                                FP
                                            </th>
                                            <th className="w-[90px] font-normal">
                                                FN
                                            </th>
                                            <th className="w-[130px] font-normal">
                                                Precision
                                            </th>
                                            <th className="w-[130px] pr-4 font-normal">
                                                Recall
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {codeRows.map(([code, stats], i) => (
                                            <tr
                                                key={code}
                                                className={cn(
                                                    'h-[52px]',
                                                    i % 2 === 0 && 'bg-muted',
                                                )}
                                            >
                                                <td className="rounded-l-lg pl-4 font-mono text-[13px]">
                                                    {code}
                                                </td>
                                                <td>{stats.tp}</td>
                                                <td>{stats.fp}</td>
                                                <td>{stats.fn}</td>
                                                <td>
                                                    {formatPercent(
                                                        stats.precision,
                                                    )}
                                                </td>
                                                <td className="rounded-r-lg pr-4">
                                                    {formatPercent(
                                                        stats.recall,
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>

                        <section className="mt-10">
                            <h2 className="text-[16px] leading-6 font-semibold">
                                Failing cases
                            </h2>
                            {latestRun.failing_cases.length === 0 ? (
                                <p className="mt-3 text-[15px] text-muted-foreground">
                                    All {latestRun.cases} cases matched their
                                    expected findings and citations.
                                </p>
                            ) : (
                                <ul className="mt-4 space-y-2">
                                    {latestRun.failing_cases.map((item) => (
                                        <li
                                            key={item.id}
                                            className="rounded-lg bg-muted px-4 py-3 text-[14px]"
                                        >
                                            <span className="font-mono font-medium">
                                                {item.id}
                                            </span>
                                            <div className="mt-1 flex flex-wrap gap-x-6 gap-y-1 text-[13px] text-muted-foreground">
                                                {item.missing.length > 0 && (
                                                    <span>
                                                        Missing:{' '}
                                                        {item.missing.join(
                                                            ', ',
                                                        )}
                                                    </span>
                                                )}
                                                {item.unexpected.length > 0 && (
                                                    <span>
                                                        Unexpected:{' '}
                                                        {item.unexpected.join(
                                                            ', ',
                                                        )}
                                                    </span>
                                                )}
                                                {item.wrong_citation.length >
                                                    0 && (
                                                    <span>
                                                        Wrong citation:{' '}
                                                        {item.wrong_citation.join(
                                                            ', ',
                                                        )}
                                                    </span>
                                                )}
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    </div>
                )}
            </main>
        </>
    );
}

function StatTile({
    label,
    value,
    detail,
}: {
    label: string;
    value: string;
    detail: string;
}) {
    return (
        <div className="rounded-xl bg-muted px-5 py-4">
            <p className="text-[13px] text-muted-foreground">{label}</p>
            <p className="mt-1 text-[24px] leading-8 font-semibold tracking-[-0.015em] text-primary">
                {value}
            </p>
            <p className="mt-1 text-[13px] text-muted-foreground">{detail}</p>
        </div>
    );
}
