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
import { HoursThresholdBars } from '@/components/avco/review/hours-threshold-bars';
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
            <div className="flex min-h-svh flex-col lg:h-svh lg:overflow-hidden">
                <header className="shrink-0 px-4 pt-6 pb-4 sm:px-6 sm:pt-8 sm:pb-6 lg:px-12">
                    <Link
                        href="/queue"
                        className="inline-flex items-center gap-1 text-[14px] leading-5 text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft className="size-4" />
                        Review queue
                    </Link>
                    <div className="mt-2 flex min-w-0 flex-col gap-3 sm:flex-row sm:items-center sm:justify-between sm:gap-6">
                        <div className="flex min-w-0 flex-col gap-1 sm:flex-row sm:items-baseline sm:gap-4">
                            <h1 className="text-[22px] leading-8 font-semibold tracking-[-0.015em] break-words sm:text-[24px]">
                                {application.applicant}
                            </h1>
                            <span className="font-mono text-[14px] break-all text-muted-foreground">
                                {application.reference}
                            </span>
                        </div>
                        <StatusPill
                            status={application.status}
                            label={application.status_label}
                        />
                    </div>
                    <p className="mt-1 text-[14px] leading-5 break-words text-muted-foreground">
                        {application.licence_type} first issue · Assigned to{' '}
                        {assigned} · {timing}
                    </p>
                </header>

                <div className="flex flex-1 flex-col gap-6 px-4 pb-6 sm:px-6 lg:min-h-0 lg:flex-row lg:gap-12 lg:px-12">
                    <DocumentPanel documents={documents} />
                    <section className="flex min-w-0 flex-1 flex-col lg:min-h-0">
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
                            className="flex-1 pt-4 lg:min-h-0 lg:overflow-y-auto"
                            role="tabpanel"
                            aria-labelledby={tabButtonId(tab)}
                        >
                            {logbook &&
                                (tab === 'findings' || tab === 'fields') && (
                                    <HoursThresholdBars bars={logbook.hours} />
                                )}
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
        <footer className="flex min-h-24 shrink-0 flex-col gap-4 bg-muted px-4 py-4 sm:flex-row sm:flex-wrap sm:items-center sm:gap-6 sm:px-6 lg:px-12">
            <p className="flex min-w-0 items-start gap-2 text-[14px] leading-5 sm:w-[272px] sm:shrink-0">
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

                    <div className="flex w-full shrink-0 flex-col gap-3 sm:w-auto sm:flex-row sm:flex-wrap">
                        <Button
                            type="button"
                            size="lg"
                            disabled={form.processing}
                            loading={
                                pendingDecision === 'approved' &&
                                form.processing
                            }
                            loadingText="Approving…"
                            onClick={() => recordDecision('approved')}
                            className="min-h-11 w-full bg-emerald-600 text-white hover:bg-emerald-700 sm:w-auto"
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
                            loading={
                                pendingDecision === 'info_requested' &&
                                form.processing
                            }
                            loadingText="Sending…"
                            onClick={() => recordDecision('info_requested')}
                            className="min-h-11 w-full bg-amber-500 text-black hover:bg-amber-600 sm:w-auto"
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
                            loading={
                                pendingDecision === 'rejected' &&
                                form.processing
                            }
                            loadingText="Rejecting…"
                            onClick={() => recordDecision('rejected')}
                            className="min-h-11 w-full sm:w-auto"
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
                        loading={claiming}
                        loadingText="Claiming…"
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
