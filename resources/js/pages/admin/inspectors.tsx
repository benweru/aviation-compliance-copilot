import { Head, useForm } from '@inertiajs/react';
import { UserPlus } from 'lucide-react';
import type { FormEvent } from 'react';
import { PageHeader } from '@/components/avco/page-header';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type InspectorRow = {
    id: number;
    name: string;
    email: string;
    created_at: string | null;
};

export default function Inspectors({
    inspectors,
}: {
    inspectors: InspectorRow[];
}) {
    const form = useForm({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post('/admin/inspectors', {
            preserveScroll: true,
            onSuccess: () => form.reset(),
            onError: () => form.reset('password', 'password_confirmation'),
        });
    };

    return (
        <>
            <Head title="Inspectors" />
            <main className="mx-auto w-full max-w-5xl px-4 pt-6 pb-8 sm:px-6 sm:pt-10 sm:pb-12">
                <PageHeader
                    title="Inspectors"
                    description="Inspector accounts are created by admins. Public sign-up always creates applicant accounts."
                />

                <div className="mt-8 grid gap-8 lg:grid-cols-[minmax(0,1fr)_360px]">
                    <section
                        aria-labelledby="inspector-list"
                        className="min-w-0"
                    >
                        <h2
                            id="inspector-list"
                            className="text-[15px] font-semibold"
                        >
                            Current inspectors ({inspectors.length})
                        </h2>
                        {inspectors.length === 0 ? (
                            <p className="mt-3 text-[14px] text-muted-foreground">
                                No inspectors yet.
                            </p>
                        ) : (
                            <ul className="mt-3 divide-y divide-border rounded-xl border border-border bg-white">
                                {inspectors.map((inspector) => (
                                    <li
                                        key={inspector.id}
                                        className="flex min-w-0 flex-col gap-1 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:gap-4"
                                    >
                                        <div className="min-w-0">
                                            <p className="truncate text-[14px] font-medium">
                                                {inspector.name}
                                            </p>
                                            <p className="text-[13px] break-all text-muted-foreground">
                                                {inspector.email}
                                            </p>
                                        </div>
                                        <p className="shrink-0 text-[13px] whitespace-nowrap text-muted-foreground">
                                            Added {inspector.created_at ?? '—'}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    <section
                        aria-labelledby="new-inspector"
                        className="avco-surface min-w-0 rounded-xl bg-muted p-4 sm:p-6"
                    >
                        <h2
                            id="new-inspector"
                            className="text-[15px] font-semibold"
                        >
                            Add an inspector
                        </h2>
                        <form onSubmit={submit} className="mt-4 grid gap-4">
                            <div className="grid gap-2">
                                <Label htmlFor="name">Full name</Label>
                                <Input
                                    id="name"
                                    value={form.data.name}
                                    onChange={(e) =>
                                        form.setData('name', e.target.value)
                                    }
                                    autoComplete="off"
                                    required
                                    className="bg-white text-base sm:text-sm"
                                />
                                <InputError message={form.errors.name} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="email">Work email</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    value={form.data.email}
                                    onChange={(e) =>
                                        form.setData('email', e.target.value)
                                    }
                                    autoComplete="off"
                                    required
                                    className="bg-white text-base sm:text-sm"
                                />
                                <InputError message={form.errors.email} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="password">
                                    Temporary password
                                </Label>
                                <Input
                                    id="password"
                                    type="password"
                                    value={form.data.password}
                                    onChange={(e) =>
                                        form.setData('password', e.target.value)
                                    }
                                    autoComplete="new-password"
                                    required
                                    className="bg-white text-base sm:text-sm"
                                />
                                <InputError message={form.errors.password} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation">
                                    Confirm password
                                </Label>
                                <Input
                                    id="password_confirmation"
                                    type="password"
                                    value={form.data.password_confirmation}
                                    onChange={(e) =>
                                        form.setData(
                                            'password_confirmation',
                                            e.target.value,
                                        )
                                    }
                                    autoComplete="new-password"
                                    required
                                    className="bg-white text-base sm:text-sm"
                                />
                            </div>
                            <p className="text-[13px] leading-5 text-muted-foreground">
                                The account is created as an inspector with a
                                verified email. Share the password privately;
                                they can change it in Settings.
                            </p>
                            <Button
                                type="submit"
                                disabled={form.processing}
                                loading={form.processing}
                                loadingText="Creating…"
                                className="min-h-11 w-full"
                            >
                                <UserPlus className="size-4" />
                                Create inspector
                            </Button>
                        </form>
                    </section>
                </div>
            </main>
        </>
    );
}
