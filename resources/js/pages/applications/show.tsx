import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { PageHeader } from '@/components/avco/page-header';
import { StatusDot } from '@/components/avco/status-dot';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { formatDate, formatDateTime } from '@/lib/format';
import type { ApplicationSummary, DocumentItem, HistoryItem } from '@/types/avco';

type Props = {
    application: ApplicationSummary;
    documents: DocumentItem[];
    history: HistoryItem[];
};

export default function ApplicationShow({ application, documents, history }: Props) {
    const isInspector = usePage().props.auth.user?.is_inspector ?? false;
    const form = useForm({ note: '' });
    const canResubmit = application.status === 'info_requested' && !isInspector;

    return (
        <>
            <Head title={application.applicant} />
            <main className="px-12 pt-10 pb-12">
                <Link
                    href="/applications"
                    className="text-[14px] text-muted-foreground hover:text-foreground"
                >
                    {isInspector ? '← Applications' : '← My applications'}
                </Link>

                <div className="mt-2">
                    <PageHeader
                        title={
                            <span className="inline-flex flex-wrap items-baseline gap-x-4 gap-y-1">
                                <span>{application.applicant}</span>
                                <span className="font-mono text-[14px] font-normal tracking-normal text-muted-foreground">
                                    {application.reference}
                                </span>
                            </span>
                        }
                        action={
                            <StatusDot
                                status={application.status}
                                label={application.status_label}
                                className="text-[15px] font-normal"
                            />
                        }
                    />
                    <p className="mt-1 text-[15px] text-muted-foreground">
                        {application.licence_type} · Submitted {formatDate(application.submitted_at)}
                    </p>
                </div>

                {canResubmit ? (
                    <form
                        className="mt-8 max-w-[720px] rounded-xl bg-muted p-6"
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.post(`/applications/${application.id}/resubmit`, {
                                preserveScroll: true,
                            });
                        }}
                    >
                        <p className="text-[13px] text-muted-foreground">Inspector's reason</p>
                        <p className="mt-2 text-[15px] leading-6">
                            {application.decision_reason}
                        </p>
                        <label htmlFor="resubmit-note" className="mt-6 block text-[14px] font-medium">
                            Your response
                        </label>
                        <Textarea
                            id="resubmit-note"
                            name="note"
                            value={form.data.note}
                            onChange={(event) => form.setData('note', event.target.value)}
                            className="mt-2 min-h-24 bg-white"
                            maxLength={2000}
                        />
                        {form.errors.note && (
                            <p className="mt-2 text-[13px] text-destructive">{form.errors.note}</p>
                        )}
                        <Button type="submit" className="mt-4" disabled={form.processing}>
                            Resubmit application
                        </Button>
                    </form>
                ) : (
                    application.decision_reason && (
                        <div className="mt-8 max-w-[720px] rounded-xl bg-muted p-6">
                            <p className="text-[13px] text-muted-foreground">Inspector's decision</p>
                            <p className="mt-2 text-[15px] leading-6">{application.decision_reason}</p>
                        </div>
                    )
                )}

                {/* Findings stay on the inspector review screen. This page is the applicant's record. */}
                <section className="mt-12 max-w-[720px]">
                    <h2 className="text-[18px] leading-7 font-semibold">Documents</h2>
                    {documents.length === 0 ? (
                        <p className="mt-4 text-[15px] text-muted-foreground">None uploaded.</p>
                    ) : (
                        <ul className="mt-4 space-y-3">
                            {documents.map((document) => (
                                <li key={document.id}>
                                    <a
                                        href={document.url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="inline-flex items-center gap-3 text-[15px] hover:text-primary"
                                    >
                                        <FileText className="size-4 text-muted-foreground" />
                                        {document.label}
                                    </a>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="mt-12 max-w-[720px]">
                    <h2 className="text-[18px] leading-7 font-semibold">History</h2>
                    {history.length === 0 ? (
                        <p className="mt-4 text-[15px] text-muted-foreground">
                            Nothing recorded yet.
                        </p>
                    ) : (
                        <ol className="mt-6">
                            {history.map((item, index) => (
                                <HistoryEntry
                                    key={item.id}
                                    item={item}
                                    last={index === history.length - 1}
                                />
                            ))}
                        </ol>
                    )}
                </section>
            </main>
        </>
    );
}

function HistoryEntry({ item, last }: { item: HistoryItem; last: boolean }) {
    return (
        <li className="relative pl-6">
            {!last && (
                <span className="absolute top-2 bottom-0 left-[3px] w-px bg-[#EDEEF1]" />
            )}
            <span className="absolute top-1.5 left-0 size-2 rounded-full bg-[#EDEEF1]" />
            <div className={last ? undefined : 'pb-6'}>
                <p className="text-[15px] leading-6 font-medium">{item.to}</p>
                <p className="text-[13px] text-muted-foreground">
                    {item.actor} · {formatDateTime(item.at)}
                </p>
                {item.reason && (
                    <p className="mt-1 text-[15px] leading-6">{item.reason}</p>
                )}
            </div>
        </li>
    );
}
