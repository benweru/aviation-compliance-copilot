import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { useState } from 'react';
import { PageHeader } from '@/components/avco/page-header';
import { StatusDot } from '@/components/avco/status-dot';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { HistoryTimeline } from '@/components/avco/history-timeline';
import { formatDate } from '@/lib/format';
import type {
    ApplicationSummary,
    DocumentItem,
    HistoryItem,
} from '@/types/avco';

type Props = {
    application: ApplicationSummary;
    documents: DocumentItem[];
    history: HistoryItem[];
    canWithdraw: boolean;
};

export default function ApplicationShow({
    application,
    documents,
    history,
    canWithdraw,
}: Props) {
    const isInspector = usePage().props.auth.user?.is_inspector ?? false;
    const form = useForm({ note: '' });
    const withdrawForm = useForm({ reason: '' });
    const [withdrawOpen, setWithdrawOpen] = useState(false);
    const canResubmit = application.status === 'info_requested' && !isInspector;

    return (
        <>
            <Head title={application.applicant} />
            <main className="px-4 pt-6 pb-8 sm:px-6 sm:pt-10 sm:pb-12">
                <div className="mx-auto max-w-[720px]">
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
                            {application.licence_type} · Submitted{' '}
                            {formatDate(application.submitted_at)}
                        </p>
                    </div>

                    {canWithdraw && (
                        <div className="mt-6">
                            <Button
                                type="button"
                                variant="outline"
                                className="border-destructive/40 text-destructive hover:bg-destructive/5 hover:text-destructive"
                                onClick={() => setWithdrawOpen(true)}
                            >
                                Withdraw application
                            </Button>
                        </div>
                    )}

                    <Dialog open={withdrawOpen} onOpenChange={setWithdrawOpen}>
                        <DialogContent>
                            <DialogTitle>
                                Withdraw this application?
                            </DialogTitle>
                            <DialogDescription>
                                This cannot be undone. Inspectors will no longer
                                review this file.
                            </DialogDescription>
                            <label
                                htmlFor="withdraw-reason"
                                className="text-[14px] font-medium"
                            >
                                Reason (optional)
                            </label>
                            <Textarea
                                id="withdraw-reason"
                                value={withdrawForm.data.reason}
                                onChange={(event) =>
                                    withdrawForm.setData(
                                        'reason',
                                        event.target.value,
                                    )
                                }
                                className="min-h-20"
                                maxLength={500}
                            />
                            {withdrawForm.errors.reason && (
                                <p className="text-[13px] text-destructive">
                                    {withdrawForm.errors.reason}
                                </p>
                            )}
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="outline">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button
                                    type="button"
                                    variant="destructive"
                                    disabled={withdrawForm.processing}
                                    loading={withdrawForm.processing}
                                    loadingText="Withdrawing…"
                                    onClick={() =>
                                        withdrawForm.post(
                                            `/applications/${application.id}/withdraw`,
                                            {
                                                preserveScroll: true,
                                                onSuccess: () =>
                                                    setWithdrawOpen(false),
                                            },
                                        )
                                    }
                                >
                                    Yes, withdraw
                                </Button>
                            </DialogFooter>
                        </DialogContent>
                    </Dialog>

                    {canResubmit ? (
                        <form
                            className="mt-8 rounded-xl bg-muted p-6"
                            onSubmit={(event) => {
                                event.preventDefault();
                                form.post(
                                    `/applications/${application.id}/resubmit`,
                                    {
                                        preserveScroll: true,
                                    },
                                );
                            }}
                        >
                            <p className="text-[13px] text-muted-foreground">
                                Inspector's reason
                            </p>
                            <p className="mt-2 text-[15px] leading-6">
                                {application.decision_reason}
                            </p>
                            <label
                                htmlFor="resubmit-note"
                                className="mt-6 block text-[14px] font-medium"
                            >
                                Your response
                            </label>
                            <Textarea
                                id="resubmit-note"
                                name="note"
                                value={form.data.note}
                                onChange={(event) =>
                                    form.setData('note', event.target.value)
                                }
                                className="mt-2 min-h-24 bg-white"
                                maxLength={2000}
                            />
                            {form.errors.note && (
                                <p className="mt-2 text-[13px] text-destructive">
                                    {form.errors.note}
                                </p>
                            )}
                            <Button
                                type="submit"
                                className="mt-4"
                                disabled={form.processing}
                                loading={form.processing}
                                loadingText="Resubmitting…"
                            >
                                Resubmit application
                            </Button>
                        </form>
                    ) : (
                        application.decision_reason && (
                            <div className="mt-8 rounded-xl bg-muted p-6">
                                <p className="text-[13px] text-muted-foreground">
                                    Inspector's decision
                                </p>
                                <p className="mt-2 text-[15px] leading-6">
                                    {application.decision_reason}
                                </p>
                            </div>
                        )
                    )}

                    {/* Findings stay on the inspector review screen. This page is the applicant's record. */}
                    <section className="mt-12">
                        <h2 className="text-[18px] leading-7 font-semibold">
                            Documents
                        </h2>
                        {documents.length === 0 ? (
                            <p className="mt-4 text-[15px] text-muted-foreground">
                                None uploaded.
                            </p>
                        ) : (
                            <ul className="mt-4 space-y-3">
                                {documents.map((document) => (
                                    <li key={document.id}>
                                        {document.available ? (
                                            <a
                                                href={document.url}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="inline-flex items-center gap-3 text-[15px] hover:text-primary"
                                            >
                                                <FileText className="size-4 text-muted-foreground" />
                                                {document.label}
                                            </a>
                                        ) : (
                                            <span className="inline-flex items-center gap-3 text-[15px] text-muted-foreground">
                                                <FileText className="size-4" />
                                                {document.label}: file lost,
                                                please submit it again
                                            </span>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    <section className="mt-12">
                        <h2 className="text-[18px] leading-7 font-semibold">
                            History
                        </h2>
                        <HistoryTimeline history={history} />
                    </section>
                </div>
            </main>
        </>
    );
}
