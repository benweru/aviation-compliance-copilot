import { router } from '@inertiajs/react';
import { BookOpen, RefreshCw } from 'lucide-react';
import { useState } from 'react';
import { Spinner } from '@/components/ui/spinner';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { Finding } from '@/types/avco';

type Check = {
    ai_mode: 'live' | 'offline' | null;
    checked_at: string | null;
    mode_label: string;
};

const REGULATIONS = 'Civil Aviation (Personnel Licensing) Regulations 2018';

export function FindingsPane({
    applicationId,
    findings,
    check,
    canRunCheck,
}: {
    applicationId: number;
    findings: Finding[];
    check: Check;
    canRunCheck: boolean;
}) {
    const [openId, setOpenId] = useState<number | null>(null);
    const [checking, setChecking] = useState(false);
    const attention = findings.filter((finding) => finding.needs_attention);
    const noted = findings.filter((finding) => !finding.needs_attention);
    const notChecked = findings.length === 0 && check.checked_at === null;

    const runCheck = () => {
        router.post(
            `/review/${applicationId}/check`,
            {},
            {
                preserveScroll: true,
                onStart: () => setChecking(true),
                onFinish: () => setChecking(false),
            },
        );
    };

    return (
        <div>
            <div className="flex items-start justify-between gap-4">
                <p
                    className={cn(
                        'text-[13px] leading-5',
                        check.ai_mode === 'live'
                            ? 'text-muted-foreground'
                            : 'text-warning',
                    )}
                >
                    {check.mode_label}
                    {check.checked_at
                        ? ` · checked ${formatDateTime(check.checked_at)}`
                        : ''}
                </p>
                {canRunCheck && (
                    <button
                        type="button"
                        onClick={runCheck}
                        disabled={checking}
                        className="inline-flex shrink-0 items-center gap-1.5 text-[14px] leading-5 text-muted-foreground hover:text-foreground disabled:opacity-50"
                    >
                        {checking ? (
                            <Spinner className="size-3.5" />
                        ) : (
                            <RefreshCw className="size-3.5" />
                        )}
                        {checking ? 'Running check…' : 'Re-run check'}
                    </button>
                )}
            </div>

            {checking && (
                <p
                    className="mt-3 flex items-center gap-2 text-[13px] leading-5 text-muted-foreground"
                    role="status"
                >
                    <Spinner className="size-3.5" />
                    Reading documents and checking against KCAA rules — this can
                    take up to a minute…
                </p>
            )}

            {notChecked ? (
                <div className="mt-6">
                    <p className="text-muted-foreground">Not checked yet</p>
                    {canRunCheck && (
                        <button
                            type="button"
                            onClick={runCheck}
                            disabled={checking}
                            className="mt-2 text-[14px] leading-5 text-muted-foreground hover:text-foreground disabled:opacity-50"
                        >
                            {checking ? (
                                <span className="inline-flex items-center gap-2">
                                    <Spinner className="size-3.5" />
                                    Running check…
                                </span>
                            ) : (
                                'Run compliance check'
                            )}
                        </button>
                    )}
                </div>
            ) : (
                <>
                    <h2 className="mt-4 text-[18px] leading-7 font-semibold">
                        Needs your attention
                    </h2>
                    {attention.length === 0 ? (
                        <p className="mt-4 text-muted-foreground">
                            Nothing needs your attention.
                        </p>
                    ) : (
                        <div className="mt-4 flex flex-col gap-6">
                            {attention.map((finding) => (
                                <FindingRow
                                    key={finding.id}
                                    finding={finding}
                                    open={openId === finding.id}
                                    onToggle={() =>
                                        setOpenId(
                                            openId === finding.id
                                                ? null
                                                : finding.id,
                                        )
                                    }
                                />
                            ))}
                        </div>
                    )}

                    {noted.length > 0 && (
                        <>
                            <h2 className="mt-10 text-[18px] leading-7 font-semibold">
                                Also noted
                            </h2>
                            <div className="mt-4 flex flex-col gap-6">
                                {noted.map((finding) => (
                                    <FindingRow
                                        key={finding.id}
                                        finding={finding}
                                        noted
                                        open={openId === finding.id}
                                        onToggle={() =>
                                            setOpenId(
                                                openId === finding.id
                                                    ? null
                                                    : finding.id,
                                            )
                                        }
                                    />
                                ))}
                            </div>
                        </>
                    )}
                </>
            )}
        </div>
    );
}

function FindingRow({
    finding,
    noted = false,
    open,
    onToggle,
}: {
    finding: Finding;
    noted?: boolean;
    open: boolean;
    onToggle: () => void;
}) {
    const source = finding.source === 'rule' ? 'Rule check' : 'AI';
    const regulation = finding.clause_ref
        ? `${finding.clause_ref}, ${REGULATIONS}`
        : null;
    const hasQuote = Boolean(finding.clause_quote || finding.clause_heading);

    return (
        <div className="flex gap-4">
            <span
                className={cn(
                    'mt-2 size-2 shrink-0 rounded-full',
                    noted ? 'bg-[#C4C9D1]' : 'bg-destructive',
                )}
            />
            <div className="min-w-0 break-words">
                <div className="font-medium break-words">{finding.title}</div>
                <div className="break-words text-muted-foreground">
                    {finding.detail}
                </div>
                <button
                    type="button"
                    aria-expanded={open}
                    onClick={onToggle}
                    className="mt-1 flex items-start gap-2 text-left text-[13px] leading-5 text-muted-foreground"
                >
                    <BookOpen className="mt-0.5 size-3.5 shrink-0" />
                    <span className="break-words">
                        {regulation ? `${regulation} · ${source}` : source}
                        {!finding.verified && (
                            <span className="text-warning">
                                {' '}
                                · Citation quote not verified
                            </span>
                        )}
                    </span>
                </button>
                {open && hasQuote && (
                    <div className="mt-2 rounded-lg bg-muted p-3 text-[13px] leading-5">
                        {finding.clause_heading && (
                            <div className="mb-1 text-[12px] leading-4 font-medium text-muted-foreground">
                                {finding.clause_heading}
                            </div>
                        )}
                        {finding.clause_quote}
                    </div>
                )}
            </div>
        </div>
    );
}
