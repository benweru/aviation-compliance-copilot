import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Check,
    MessageSquareWarning,
    UserCheck,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { DocumentPanel } from '@/components/avco/document-panel';
import { FieldsPane } from '@/components/avco/review/fields-pane';
import { FindingsPane } from '@/components/avco/review/findings-pane';
import { LogbookPane } from '@/components/avco/review/logbook-pane';
import { HistoryTimeline } from '@/components/avco/history-timeline';
import { StatusPill } from '@/components/avco/status-dot';
import { tabButtonId, tabPanelId, TextTabs } from '@/components/avco/text-tabs';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { formatDate } from '@/lib/format';
import type {
    ApplicationSummary,
    DocumentItem,
    FieldRow,
    Finding,
    HistoryItem,
    LogbookSummary,
} from '@/types/avco';

type Check = {
    ai_mode: 'live' | 'offline' | null;
    checked_at: string | null;
    mode_label: string;
};

type Props = {
    application: ApplicationSummary;
    documents: DocumentItem[];
    findings: Finding[];
    fields: FieldRow[];
    logbook: LogbookSummary;
    history: HistoryItem[];
    check: Check;
    can: { claim: boolean; decide: boolean; runCheck: boolean };
};

export default function Show({
    application,
    documents,
    findings,
    fields,
    logbook,
    history,
    check,
    can,
}: Props) {
    const [tab, setTab] = useState('findings');
    const assigned = application.inspector?.name ?? 'Unassigned';
    const timing = application.closed
        ? `Decided ${formatDate(application.decided_at)}`
        : `Submitted ${formatDate(application.submitted_at)} · ${application.days_waiting} of ${application.sla_days} days`;

    return (
        <>
            <Head title={application.reference} />
            <div className="flex h-svh flex-col overflow-hidden">
                <header className="shrink-0 px-12 pt-8 pb-6">
                    <Link
                        href="/queue"
                        className="inline-flex items-center gap-1 text-[14px] leading-5 text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft className="size-4" />
                        Review queue
                    </Link>
                    <div className="mt-2 flex items-center justify-between gap-6">
                        <div className="flex min-w-0 items-baseline gap-4">
                            <h1 className="text-[24px] leading-8 font-semibold tracking-[-0.015em]">
                                {application.applicant}
                            </h1>
                            <span className="shrink-0 font-mono text-[14px] text-muted-foreground">
                                {application.reference}
                            </span>
                        </div>
                        <StatusPill
                            status={application.status}
                            label={application.status_label}
                        />
                    </div>
                    <p className="mt-1 text-[14px] leading-5 text-muted-foreground">
                        {application.licence_type} first issue · Assigned to{' '}
                        {assigned} · {timing}
                    </p>
                </header>

                <div className="flex min-h-0 flex-1 gap-12 px-12 pb-6">
                    <DocumentPanel documents={documents} />
                    <section className="flex min-h-0 min-w-0 flex-1 flex-col">
                        <TextTabs
                            active={tab}
                            onSelect={setTab}
                            tabs={[
                                {
                                    key: 'findings',
                                    label: 'Findings',
                                    count: findings.length,
                                },
                                {
                                    key: 'fields',
                                    label: 'Extracted fields',
                                    count: fields.length,
                                },
                                {
                                    key: 'logbook',
                                    label: 'Logbook',
                                    count: logbook ? '1 page' : '–',
                                },
                                {
                                    key: 'history',
                                    label: 'History',
                                    count: history.length,
                                },
                            ]}
                        />
                        <div
                            id={tabPanelId(tab)}
                            className="min-h-0 flex-1 overflow-y-auto pt-4"
                            role="tabpanel"
                            aria-labelledby={tabButtonId(tab)}
                        >
                            {tab === 'findings' && (
                                <FindingsPane
                                    applicationId={application.id}
                                    findings={findings}
                                    check={check}
                                    canRunCheck={can.runCheck}
                                />
                            )}
                            {tab === 'fields' && <FieldsPane fields={fields} />}
                            {tab === 'logbook' && (
                                <LogbookPane logbook={logbook} />
                            )}
                            {tab === 'history' && (
                                <HistoryTimeline history={history} />
                            )}
                        </div>
                    </section>
                </div>

                <ReviewDecisionFooter
                    application={application}
                    findings={findings}
                    can={can}
                />
            </div>
        </>
    );
}

type Decision = 'approved' | 'rejected' | 'info_requested';

function ReviewDecisionFooter({
    application,
    findings,
    can,
}: {
    application: ApplicationSummary;
    findings: Finding[];
    can: { claim: boolean; decide: boolean; runCheck: boolean };
}) {
    const blocking = findings.some(
        (finding) => finding.severity === 'blocking',
    );
    const form = useForm<{ decision: Decision; reason: string }>({
        decision: blocking ? 'rejected' : 'approved',
        reason: '',
    });
    const [claiming, setClaiming] = useState(false);
    const [pendingDecision, setPendingDecision] = useState<Decision | null>(
        null,
    );

    const submit = (decision: Decision) => {
        form.transform((data) => ({ ...data, decision }));
        form.post(`/review/${application.id}/decision`, {
            preserveScroll: true,
            onFinish: () => setPendingDecision(null),
        });
    };

    const recordDecision = (decision: Decision) => {
        if (form.processing) {
            return;
        }
        setPendingDecision(decision);
        form.setData('decision', decision);
        submit(decision);
    };

    return (
        <footer className="flex min-h-24 shrink-0 flex-wrap items-center gap-6 bg-muted px-12 py-4">
            <p className="flex w-[272px] shrink-0 items-start gap-2 text-[14px] leading-5 whitespace-nowrap">
                <UserCheck className="mt-0.5 size-4 shrink-0" />
                <span className="font-medium">
                    AI suggests, the inspector decides.
                </span>
            </p>

            {can.decide ? (
                <div className="flex min-w-0 flex-1 flex-wrap items-end gap-4">
                    <div className="flex min-w-0 flex-1 flex-col gap-2">
                        <label
                            htmlFor="decision-reason"
                            className="text-[13px] font-medium text-muted-foreground"
                        >
                            Decision reason
                        </label>
                        <Textarea
                            id="decision-reason"
                            value={form.data.reason}
                            onChange={(event) =>
                                form.setData('reason', event.target.value)
                            }
                            placeholder="Reason (required)"
                            disabled={form.processing}
                            aria-invalid={Boolean(
                                form.errors.reason || form.errors.decision,
                            )}
                            className="min-h-14 resize-none bg-white"
                        />
                        {(form.errors.reason || form.errors.decision) && (
                            <p className="text-[13px] leading-4 text-destructive">
                                {form.errors.reason}
                                {form.errors.reason && form.errors.decision
                                    ? ' '
                                    : ''}
                                {form.errors.decision}
                            </p>
                        )}
                    </div>

                    <div className="flex shrink-0 flex-wrap items-center gap-3">
                        <Button
                            type="button"
                            size="lg"
                            disabled={form.processing}
                            onClick={() => recordDecision('approved')}
                            className="bg-emerald-600 text-white hover:bg-emerald-700"
                        >
                            <Check className="size-4" />
                            {pendingDecision === 'approved' && form.processing
                                ? 'Approving…'
                                : 'Approve'}
                        </Button>
                        <Button
                            type="button"
                            size="lg"
                            disabled={form.processing}
                            onClick={() => recordDecision('info_requested')}
                            className="bg-amber-500 text-black hover:bg-amber-600"
                        >
                            <MessageSquareWarning className="size-4" />
                            {pendingDecision === 'info_requested' &&
                            form.processing
                                ? 'Sending…'
                                : 'Request changes'}
                        </Button>
                        <Button
                            type="button"
                            size="lg"
                            variant="destructive"
                            disabled={form.processing}
                            onClick={() => recordDecision('rejected')}
                        >
                            <X className="size-4" />
                            {pendingDecision === 'rejected' && form.processing
                                ? 'Rejecting…'
                                : 'Reject'}
                        </Button>
                    </div>
                </div>
            ) : can.claim ? (
                <>
                    <p className="flex-1 text-[14px] leading-5 text-muted-foreground">
                        Claim this application to record a decision.
                    </p>
                    <Button
                        type="button"
                        disabled={claiming}
                        onClick={() =>
                            router.post(
                                `/review/${application.id}/claim`,
                                {},
                                {
                                    preserveScroll: true,
                                    onStart: () => setClaiming(true),
                                    onFinish: () => setClaiming(false),
                                },
                            )
                        }
                    >
                        Claim application
                    </Button>
                </>
            ) : application.closed ? (
                <p className="flex min-w-0 flex-1 items-baseline gap-3 text-[14px] leading-5">
                    <span className="shrink-0 font-medium">
                        Decided: {application.status_label}
                    </span>
                    {application.decision_reason && (
                        <span
                            className="truncate text-muted-foreground"
                            title={application.decision_reason}
                        >
                            {application.decision_reason}
                        </span>
                    )}
                </p>
            ) : (
                <p className="text-[14px] leading-5 text-muted-foreground">
                    Assigned to {application.inspector?.name ?? 'Unassigned'}.
                </p>
            )}
        </footer>
    );
}
