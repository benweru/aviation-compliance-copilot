import { Head, router } from '@inertiajs/react';
import { ShieldAlert, ShieldCheck } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Pagination } from '@/components/avco/application-table';
import { PageHeader } from '@/components/avco/page-header';
import type { Paginated } from '@/types/avco';

interface AuditEventRow {
    sequence: number;
    occurred_at: string;
    actor: string;
    action: string;
    reference: string;
    hash: string;
}

interface AuditTrailProps {
    events: Paginated<AuditEventRow>;
    chain: {
        intact: boolean;
        broken_sequence: number | null;
    };
    filters: {
        reference: string;
        action: string;
        actor_id: number | null;
        from: string | null;
        to: string | null;
    };
    filterOptions: {
        actions: string[];
        actors: { id: number; name: string }[];
    };
}

export default function AuditTrail({
    events,
    chain,
    filters,
    filterOptions,
}: AuditTrailProps) {
    const [reference, setReference] = useState(filters.reference);
    const [action, setAction] = useState(filters.action);
    const [actorId, setActorId] = useState(
        filters.actor_id != null ? String(filters.actor_id) : '',
    );
    const [from, setFrom] = useState(filters.from ?? '');
    const [to, setTo] = useState(filters.to ?? '');

    function queryParams() {
        const params: Record<string, string> = {};
        const ref = reference.trim();
        if (ref) params.reference = ref;
        if (action) params.action = action;
        if (actorId) params.actor_id = actorId;
        if (from) params.from = from;
        if (to) params.to = to;

        return params;
    }

    function handleFilter(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get('/audit', queryParams(), {
            preserveState: true,
            replace: true,
        });
    }

    function handleReset() {
        setReference('');
        setAction('');
        setActorId('');
        setFrom('');
        setTo('');
        router.get('/audit', {}, { preserveState: true, replace: true });
    }

    const hasFilters =
        Boolean(filters.reference) ||
        Boolean(filters.action) ||
        filters.actor_id != null ||
        Boolean(filters.from) ||
        Boolean(filters.to);

    return (
        <>
            <Head title="Audit trail" />
            <main className="px-4 pt-6 pb-8 sm:px-6 sm:pt-10 sm:pb-12">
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
                    className="mt-8 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6"
                >
                    <LabelledInput
                        id="audit-reference"
                        label="Reference"
                        value={reference}
                        onChange={setReference}
                        placeholder="PEL-2026-04801"
                        className="w-full sm:max-w-xs"
                    />
                    <div className="grid gap-1">
                        <label
                            htmlFor="audit-action"
                            className="text-[12px] font-medium text-muted-foreground"
                        >
                            Action
                        </label>
                        <select
                            id="audit-action"
                            value={action}
                            onChange={(e) => setAction(e.target.value)}
                            className="h-11 min-h-11 w-full rounded-md border border-input bg-background px-3 text-base md:text-sm"
                        >
                            <option value="">All actions</option>
                            {filterOptions.actions.map((item) => (
                                <option key={item} value={item}>
                                    {item}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid gap-1">
                        <label
                            htmlFor="audit-actor"
                            className="text-[12px] font-medium text-muted-foreground"
                        >
                            Actor
                        </label>
                        <select
                            id="audit-actor"
                            value={actorId}
                            onChange={(e) => setActorId(e.target.value)}
                            className="h-11 min-h-11 w-full rounded-md border border-input bg-background px-3 text-base md:text-sm"
                        >
                            <option value="">All actors</option>
                            {filterOptions.actors.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </select>
                    </div>
                    <LabelledInput
                        id="audit-from"
                        label="From"
                        type="date"
                        value={from}
                        onChange={setFrom}
                        className="w-full"
                    />
                    <LabelledInput
                        id="audit-to"
                        label="To"
                        type="date"
                        value={to}
                        onChange={setTo}
                        className="w-full"
                    />
                    <div className="flex flex-wrap gap-2 sm:col-span-2 lg:col-span-3">
                        <button
                            type="submit"
                            className="min-h-11 flex-1 rounded-md bg-primary px-4 text-[14px] font-medium text-primary-foreground hover:bg-primary/90 sm:flex-none"
                        >
                            Apply
                        </button>
                        {hasFilters && (
                            <button
                                type="button"
                                onClick={handleReset}
                                className="min-h-11 flex-1 rounded-md border border-input bg-background px-3 text-[14px] sm:flex-none"
                            >
                                Reset
                            </button>
                        )}
                    </div>
                </form>

                <div className="mt-6 flex flex-col gap-3 md:hidden">
                    {events.data.length === 0 ? (
                        <p className="py-10 text-center text-muted-foreground">
                            No audit events found.
                        </p>
                    ) : (
                        events.data.map((event) => (
                            <article
                                key={event.sequence}
                                className="rounded-lg border border-border bg-background p-4 text-[14px]"
                            >
                                <p className="font-mono text-[13px] text-muted-foreground">
                                    #{event.sequence} · {event.occurred_at}
                                </p>
                                <p className="mt-2 font-medium break-words">
                                    {event.actor}
                                </p>
                                <p className="mt-1 font-medium break-words text-primary">
                                    {event.action}
                                </p>
                                <p className="mt-2 font-mono text-[13px] break-all">
                                    {event.reference || '—'}
                                </p>
                                <p className="mt-2 font-mono text-[12px] break-all text-muted-foreground">
                                    {event.hash}
                                </p>
                            </article>
                        ))
                    )}
                </div>

                <div className="mt-6 hidden overflow-x-auto rounded-xl border border-border bg-background md:block">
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
                            {events.data.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={6}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        No audit events found.
                                    </td>
                                </tr>
                            ) : (
                                events.data.map((event) => (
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
                <Pagination
                    shown={events.data.length}
                    total={events.total}
                    prev={events.prev_page_url}
                    next={events.next_page_url}
                />
            </main>
        </>
    );
}

function LabelledInput({
    id,
    label,
    value,
    onChange,
    placeholder,
    type = 'text',
    className,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    placeholder?: string;
    type?: string;
    className?: string;
}) {
    return (
        <div className="grid gap-1">
            <label
                htmlFor={id}
                className="text-[12px] font-medium text-muted-foreground"
            >
                {label}
            </label>
            <input
                id={id}
                name={id}
                type={type}
                value={value}
                onChange={(e) => onChange(e.target.value)}
                placeholder={placeholder}
                className={`h-11 min-h-11 w-full rounded-md border border-input bg-background px-3 text-base focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none md:text-sm ${className ?? ''}`}
            />
        </div>
    );
}
