import { Head } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { PageHeader } from '@/components/avco/page-header';

const RECORDS = ['Submission', 'Claim', 'Compliance check run', 'Decision'];

export default function AuditTrail() {
    return (
        <>
            <Head title="Audit trail" />
            <main className="px-12 pt-10 pb-12">
                <PageHeader
                    title="Audit trail"
                    description="Who did what to each application."
                />

                <div className="mt-10 max-w-[720px] rounded-xl bg-muted p-10">
                    <ShieldCheck className="size-6 text-primary" />
                    <h2 className="mt-4 text-[18px] leading-7 font-semibold">Arriving in phase 2</h2>
                    <p className="mt-3 text-[15px] leading-6">
                        Every status change and AI check will be written to an append-only log.
                        Each entry stores the SHA-256 hash of the one before it, so any edit
                        breaks the chain and a verify command finds it.
                    </p>
                    <ul className="mt-6 space-y-1 text-[13px] text-muted-foreground">
                        {RECORDS.map((record) => (
                            <li key={record}>{record}</li>
                        ))}
                    </ul>
                </div>
            </main>
        </>
    );
}
