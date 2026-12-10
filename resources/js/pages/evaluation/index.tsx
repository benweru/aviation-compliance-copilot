import { Head } from '@inertiajs/react';
import { FlaskConical } from 'lucide-react';
import { PageHeader } from '@/components/avco/page-header';

const MEASURES = ['Defect recall', 'Citation accuracy', 'False alarms per application'];

export default function Evaluation() {
    return (
        <>
            <Head title="AI evaluation" />
            <main className="px-12 pt-10 pb-12">
                <PageHeader
                    title="AI evaluation"
                    description="How well the pre-check finds known problems."
                />

                <div className="mt-10 max-w-[720px] rounded-xl bg-muted p-10">
                    <FlaskConical className="size-6 text-primary" />
                    <h2 className="mt-4 text-[18px] leading-7 font-semibold">Arriving in phase 2</h2>
                    <p className="mt-3 text-[15px] leading-6">
                        A set of 36 synthetic applications with planted defects measures how well
                        AvCo finds problems (defect recall) and whether every cited clause is real
                        and correctly quoted (citation accuracy).
                    </p>
                    <ul className="mt-6 space-y-1 text-[13px] text-muted-foreground">
                        {MEASURES.map((measure) => (
                            <li key={measure}>{measure}</li>
                        ))}
                    </ul>
                </div>
            </main>
        </>
    );
}
