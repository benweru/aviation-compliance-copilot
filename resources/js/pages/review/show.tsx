import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';
import { DocumentPanel } from '@/components/avco/document-panel';
import { DecisionFooter } from '@/components/avco/review/decision-footer';
import { FieldsPane } from '@/components/avco/review/fields-pane';
import { FindingsPane } from '@/components/avco/review/findings-pane';
import { LogbookPane } from '@/components/avco/review/logbook-pane';
import { HistoryTimeline } from '@/components/avco/history-timeline';
import { StatusPill } from '@/components/avco/status-dot';
import { tabButtonId, tabPanelId, TextTabs } from '@/components/avco/text-tabs';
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

                <DecisionFooter
                    application={application}
                    findings={findings}
                    can={can}
                />
            </div>
        </>
    );
}
