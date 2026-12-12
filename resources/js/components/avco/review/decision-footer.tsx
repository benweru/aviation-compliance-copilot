import { router, useForm } from '@inertiajs/react';
import { UserCheck } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import type { ApplicationSummary, Finding } from '@/types/avco';

type Decision = 'approved' | 'rejected' | 'info_requested';

export function DecisionFooter({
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
    const form = useForm<{ decision: 'approved' | 'rejected'; reason: string }>(
        {
            decision: blocking ? 'rejected' : 'approved',
            reason: '',
        },
    );
    const [claiming, setClaiming] = useState(false);

    const submit = (decision: Decision) => {
        form.transform((data) => ({ ...data, decision }));
        form.post(`/review/${application.id}/decision`, {
            preserveScroll: true,
        });
    };

    return (
        <footer className="flex shrink-0 flex-col gap-4 bg-muted px-4 py-4 sm:flex-row sm:flex-wrap sm:items-center sm:gap-6 sm:px-6 lg:px-12">
            <p className="flex min-w-0 items-start gap-2 text-[14px] leading-5 sm:w-[272px] sm:shrink-0">
                <UserCheck className="mt-0.5 size-4 shrink-0" />
                <span className="font-medium">
                    AI suggests, the inspector decides.
                </span>
            </p>

            {can.decide ? (
                <form
                    className="flex min-w-0 flex-1 items-center gap-6"
                    onSubmit={(event) => {
                        event.preventDefault();
                        submit(form.data.decision);
                    }}
                >
                    <ToggleGroup
                        type="single"
                        value={form.data.decision}
                        disabled={form.processing}
                        aria-label="Decision"
                        onValueChange={(value) => {
                            if (value === 'approved' || value === 'rejected') {
                                form.setData('decision', value);
                            }
                        }}
                        className="h-10 w-[200px] shrink-0 gap-0 rounded-lg bg-accent p-1"
                    >
                        <ToggleGroupItem
                            value="approved"
                            className="h-8 flex-1 rounded-md text-[14px] font-normal text-muted-foreground shadow-none hover:bg-transparent hover:text-foreground data-[state=on]:bg-white data-[state=on]:font-medium data-[state=on]:text-success data-[state=on]:shadow-sm"
                        >
                            Approve
                        </ToggleGroupItem>
                        <ToggleGroupItem
                            value="rejected"
                            className="h-8 flex-1 rounded-md text-[14px] font-normal text-muted-foreground shadow-none hover:bg-transparent hover:text-foreground data-[state=on]:bg-white data-[state=on]:font-medium data-[state=on]:text-destructive data-[state=on]:shadow-sm"
                        >
                            Reject
                        </ToggleGroupItem>
                    </ToggleGroup>

                    <div className="min-w-0 flex-1">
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
                            aria-describedby={
                                form.errors.reason || form.errors.decision
                                    ? 'decision-error'
                                    : undefined
                            }
                            className="h-14 resize-none"
                        />
                        {(form.errors.reason || form.errors.decision) && (
                            <p
                                id="decision-error"
                                className="mt-1 text-[13px] leading-4 text-destructive"
                            >
                                {form.errors.reason}
                                {form.errors.reason && form.errors.decision
                                    ? ' '
                                    : ''}
                                {form.errors.decision}
                            </p>
                        )}
                    </div>

                    <button
                        type="button"
                        disabled={form.processing}
                        onClick={() => submit('info_requested')}
                        className="avco-btn shrink-0 rounded-sm text-[14px] leading-5 text-muted-foreground hover:text-foreground disabled:opacity-50"
                    >
                        Request more information
                    </button>
                    <Button
                        type="submit"
                        disabled={form.processing}
                        className="avco-btn avco-btn-primary shrink-0"
                    >
                        <span className="avco-loading-btn__stack">
                            <span
                                className={
                                    form.processing
                                        ? 'avco-loading-btn__idle avco-loading-btn__idle--hidden'
                                        : 'avco-loading-btn__idle'
                                }
                                aria-hidden={form.processing}
                            >
                                {form.data.decision === 'rejected'
                                    ? 'Record rejection'
                                    : 'Record approval'}
                            </span>
                            <span
                                className={
                                    form.processing
                                        ? 'avco-loading-btn__busy'
                                        : 'avco-loading-btn__busy avco-loading-btn__busy--hidden'
                                }
                                aria-hidden={!form.processing}
                            >
                                <span className="avco-spinner-ring" />
                                {form.data.decision === 'rejected'
                                    ? 'Record rejection'
                                    : 'Record approval'}
                            </span>
                        </span>
                    </Button>
                </form>
            ) : can.claim ? (
                <>
                    <p className="flex-1 text-[14px] leading-5 text-muted-foreground">
                        Claim this application to record a decision.
                    </p>
                    <Button
                        type="button"
                        disabled={claiming}
                        className="avco-btn avco-btn-primary"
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
                        <span className="avco-loading-btn__stack">
                            <span
                                className={
                                    claiming
                                        ? 'avco-loading-btn__idle avco-loading-btn__idle--hidden'
                                        : 'avco-loading-btn__idle'
                                }
                                aria-hidden={claiming}
                            >
                                Claim application
                            </span>
                            <span
                                className={
                                    claiming
                                        ? 'avco-loading-btn__busy'
                                        : 'avco-loading-btn__busy avco-loading-btn__busy--hidden'
                                }
                                aria-hidden={!claiming}
                            >
                                <span className="avco-spinner-ring" />
                                Claim application
                            </span>
                        </span>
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
