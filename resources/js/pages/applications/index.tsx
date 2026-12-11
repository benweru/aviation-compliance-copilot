import { Head, Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import {
    ApplicationTable,
    Pagination,
} from '@/components/avco/application-table';
import { PageHeader } from '@/components/avco/page-header';
import { Button } from '@/components/ui/button';
import type { ApplicationRow, Paginated } from '@/types/avco';

type Props = {
    applications: Paginated<ApplicationRow>;
    canCreate: boolean;
};

export default function Applications({ applications, canCreate }: Props) {
    const isInspector = usePage().props.auth.user?.is_inspector ?? false;

    return (
        <>
            <Head title={isInspector ? 'Applications' : 'My applications'} />
            <main className="px-12 pt-10 pb-12">
                <div
                    className={
                        isInspector ? undefined : 'mx-auto max-w-[720px]'
                    }
                >
                    <PageHeader
                        title={isInspector ? 'Applications' : 'My applications'}
                        description={
                            isInspector
                                ? 'Every application, newest first.'
                                : 'Track your licence applications. Inspectors review each one.'
                        }
                        action={
                            canCreate ? (
                                <Button size="lg" asChild>
                                    <Link href="/applications/create">
                                        <Plus />
                                        New application
                                    </Link>
                                </Button>
                            ) : undefined
                        }
                    />

                    <div className="mt-8">
                        <ApplicationTable
                            rows={applications.data}
                            showFlags={isInspector}
                            hrefFor={(row) =>
                                isInspector
                                    ? `/review/${row.id}`
                                    : `/applications/${row.id}`
                            }
                        />
                        <Pagination
                            shown={applications.data.length}
                            total={applications.total}
                            prev={applications.prev_page_url}
                            next={applications.next_page_url}
                        />
                    </div>
                </div>
            </main>
        </>
    );
}
