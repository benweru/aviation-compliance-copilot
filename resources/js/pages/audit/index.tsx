import { Head, router } from '@inertiajs/react';
import { ShieldAlert, ShieldCheck } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { PageHeader } from '@/components/avco/page-header';

interface AuditEventRow {
    sequence: number;
    occurred_at: string;
    actor: string;
    action: string;
    reference: string;
    hash: string;
}

interface AuditTrailProps {
    events: AuditEventRow[];
    chain: {
        intact: boolean;
        broken_sequence: number | null;
    };
    filters: {
        reference: string;
    };
}

export default function AuditTrail({
    events,
    chain,
    filters,
}: AuditTrailProps) {
    const [reference, setReference] = useState(filters.reference);

    function handleFilter(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const trimmed = reference.trim();
        router.get('/audit', trimmed ? { reference: trimmed } : {}, {
            preserveState: true,
            replace: true,
        });
    }

    function handleClear() {
        setReference('');
        router.get('/audit', {}, { preserveState: true, replace: true });
    }

    return (
        <>
            <Head title="Audit trail" />
            <main className="px-12 pt-10 pb-12">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <PageHeader
                        title="Audit trail"
                        description="Append-only hash-chained log of application activity."
                    />

                    <div
                        className={
                            chain.intact
                                ? 'inline-flex items-center gap-2 rounded-full border border-emerald-200 bg-emerald-50 px-3.5 py-1.5 text-[13px] font-medium text-emerald-800'
                                : 'inline-flex items-center gap-2 rounded-full border border-red-200 bg-red-50 px-3.5 py-1.5 text-[13px] font-medium text-red-800'
                        }
                    >
                        {chain.intact ? (
                            <>
                                <ShieldCheck className="size-4" />
                                <span>Chain verified ✓</span>
                            </>
                        ) : (
                            <>
                                <ShieldAlert className="size-4" />
                                <span>Broken at #{chain.broken_sequence}</span>
                            </>
                        )}
                    </div>
                </div>

                <form
                    method="get"
                    action="/audit"
                    onSubmit={handleFilter}
                    className="mt-8 flex flex-wrap items-center gap-3"
                >
                    <label htmlFor="audit-reference" className="sr-only">
                        Filter by reference
                    </label>
                    <input
                        id="audit-reference"
                        name="reference"
                        type="text"
                        value={reference}
                        onChange={(e) => setReference(e.target.value)}
                        placeholder="Filter by reference (e.g. PEL-2026-04801)"
                        className="h-9 w-72 rounded-md border border-input bg-background px-3 text-[14px] text-foreground placeholder:text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    />
                    <button
                        type="submit"
                        className="h-9 rounded-md bg-primary px-4 text-[14px] font-medium text-primary-foreground hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        Filter
                    </button>
                    {filters.reference && (
                        <button
                            type="button"
                            onClick={handleClear}
                            className="h-9 rounded-md border border-input bg-background px-3 text-[14px] text-foreground hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        >
                            Clear
                        </button>
                    )}
                </form>

                <div className="mt-6 overflow-x-auto rounded-xl border border-border bg-background">
                    <table className="w-full border-collapse text-left text-[14px]">
                        <thead>
                            <tr className="border-b border-border bg-muted/50 text-[12px] font-medium tracking-wide text-muted-foreground uppercase">
                                <th className="px-4 py-3">#</th>
                                <th className="px-4 py-3">Time (EAT)</th>
                                <th className="px-4 py-3">Actor</th>
                                <th className="px-4 py-3">Action</th>
                                <th className="px-4 py-3">Reference</th>
                                <th className="px-4 py-3">Hash</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {events.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={6}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        No audit events found.
                                    </td>
                                </tr>
                            ) : (
                                events.map((event) => (
                                    <tr
                                        key={event.sequence}
                                        className="hover:bg-muted/30"
                                    >
                                        <td className="px-4 py-3 font-mono text-[13px] text-muted-foreground">
                                            {event.sequence}
                                        </td>
                                        <td className="px-4 py-3 whitespace-nowrap text-foreground">
                                            {event.occurred_at}
                                        </td>
                                        <td className="px-4 py-3 text-foreground">
                                            {event.actor}
                                        </td>
                                        <td className="px-4 py-3 font-medium text-primary">
                                            {event.action}
                                        </td>
                                        <td className="px-4 py-3 font-mono text-[13px] text-foreground">
                                            {event.reference || '—'}
                                        </td>
                                        <td className="px-4 py-3 font-mono text-[13px] text-muted-foreground">
                                            {event.hash}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </main>
        </>
    );
}
