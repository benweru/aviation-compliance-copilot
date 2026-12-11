import { Head, Link, useForm } from '@inertiajs/react';
import { Upload } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { PageHeader } from '@/components/avco/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

type ApplicationForm = {
    full_name: string;
    date_of_birth: string;
    nationality: string;
    national_id: string;
    declared_total_hours: string;
    declared_pic_hours: string;
    declared_solo_hours: string;
    declared_cross_country_hours: string;
    medical_class: string;
    medical_certificate: File | null;
    logbook: File | null;
    identity_document: File | null;
};

const controlClass = 'h-10 rounded-lg text-[15px] shadow-xs md:text-[15px]';

export default function CreateApplication() {
    const form = useForm<ApplicationForm>({
        full_name: '',
        date_of_birth: '',
        nationality: 'Kenyan',
        national_id: '',
        declared_total_hours: '',
        declared_pic_hours: '',
        declared_solo_hours: '',
        declared_cross_country_hours: '',
        medical_class: '2',
        medical_certificate: null,
        logbook: null,
        identity_document: null,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        // The documents are files, so the body has to be multipart FormData.
        form.post('/applications', { forceFormData: true });
    };

    const percent = form.progress?.percentage ?? 0;

    return (
        <>
            <Head title="New application" />
            <main className="px-12 pt-10 pb-12">
                <div className="max-w-[720px]">
                    <Link
                        href="/applications"
                        className="text-[14px] text-muted-foreground hover:text-foreground"
                    >
                        ← My applications
                    </Link>

                    <div className="mt-2">
                        <PageHeader
                            title="New application"
                            description="Private Pilot Licence (Aeroplane) · first issue"
                        />
                    </div>

                    <form onSubmit={submit} className="mt-10 space-y-12">
                        <section>
                            <SectionHeading
                                title="About you"
                                helper="As they should appear on the licence and your identity document."
                            />
                            <div className="mt-6 grid grid-cols-2 gap-x-6 gap-y-5">
                                <Field
                                    id="full_name"
                                    label="Full name"
                                    error={form.errors.full_name}
                                >
                                    <Input
                                        id="full_name"
                                        name="full_name"
                                        value={form.data.full_name}
                                        onChange={(event) =>
                                            form.setData(
                                                'full_name',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="name"
                                        autoFocus
                                        aria-invalid={Boolean(
                                            form.errors.full_name,
                                        )}
                                        className={controlClass}
                                    />
                                </Field>
                                <Field
                                    id="date_of_birth"
                                    label="Date of birth"
                                    error={form.errors.date_of_birth}
                                >
                                    <Input
                                        id="date_of_birth"
                                        name="date_of_birth"
                                        type="date"
                                        value={form.data.date_of_birth}
                                        onChange={(event) =>
                                            form.setData(
                                                'date_of_birth',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="bday"
                                        aria-invalid={Boolean(
                                            form.errors.date_of_birth,
                                        )}
                                        className={controlClass}
                                    />
                                </Field>
                                <Field
                                    id="nationality"
                                    label="Nationality"
                                    error={form.errors.nationality}
                                >
                                    <Input
                                        id="nationality"
                                        name="nationality"
                                        value={form.data.nationality}
                                        onChange={(event) =>
                                            form.setData(
                                                'nationality',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="country-name"
                                        aria-invalid={Boolean(
                                            form.errors.nationality,
                                        )}
                                        className={controlClass}
                                    />
                                </Field>
                                <Field
                                    id="national_id"
                                    label="National ID"
                                    error={form.errors.national_id}
                                >
                                    <Input
                                        id="national_id"
                                        name="national_id"
                                        value={form.data.national_id}
                                        onChange={(event) =>
                                            form.setData(
                                                'national_id',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="off"
                                        aria-invalid={Boolean(
                                            form.errors.national_id,
                                        )}
                                        className={controlClass}
                                    />
                                </Field>
                            </div>
                        </section>

                        <section>
                            <SectionHeading
                                title="Experience and medical"
                                helper="Enter totals from your logbook. PPL(A) needs at least 40 h, including 10 h solo and 5 h solo cross-country."
                            />
                            <div className="mt-6 grid grid-cols-2 gap-x-6 gap-y-5">
                                <HoursField
                                    id="declared_total_hours"
                                    label="Total hours"
                                    value={form.data.declared_total_hours}
                                    error={form.errors.declared_total_hours}
                                    onChange={(value) =>
                                        form.setData(
                                            'declared_total_hours',
                                            value,
                                        )
                                    }
                                />
                                <HoursField
                                    id="declared_pic_hours"
                                    label="Pilot in command hours"
                                    value={form.data.declared_pic_hours}
                                    error={form.errors.declared_pic_hours}
                                    onChange={(value) =>
                                        form.setData(
                                            'declared_pic_hours',
                                            value,
                                        )
                                    }
                                />
                                <HoursField
                                    id="declared_solo_hours"
                                    label="Solo hours"
                                    value={form.data.declared_solo_hours}
                                    error={form.errors.declared_solo_hours}
                                    onChange={(value) =>
                                        form.setData(
                                            'declared_solo_hours',
                                            value,
                                        )
                                    }
                                />
                                <HoursField
                                    id="declared_cross_country_hours"
                                    label="Solo cross-country hours"
                                    value={
                                        form.data.declared_cross_country_hours
                                    }
                                    error={
                                        form.errors.declared_cross_country_hours
                                    }
                                    onChange={(value) =>
                                        form.setData(
                                            'declared_cross_country_hours',
                                            value,
                                        )
                                    }
                                />
                                <Field
                                    id="medical_class"
                                    label="Medical class"
                                    error={form.errors.medical_class}
                                >
                                    <select
                                        id="medical_class"
                                        name="medical_class"
                                        value={form.data.medical_class}
                                        onChange={(event) =>
                                            form.setData(
                                                'medical_class',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            form.errors.medical_class,
                                        )}
                                        className={cn(
                                            'flex h-10 w-full rounded-lg border border-input bg-transparent px-3 text-[15px] shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50',
                                            form.errors.medical_class &&
                                                'border-destructive',
                                        )}
                                    >
                                        <option value="1">Class 1</option>
                                        <option value="2">Class 2</option>
                                        <option value="3">Class 3</option>
                                    </select>
                                </Field>
                            </div>
                        </section>

                        <section>
                            <SectionHeading
                                title="Documents"
                                helper="PDF, PNG or JPG, up to 10 MB each. Use synthetic documents only in this demo."
                            />
                            <div className="mt-6 grid gap-3">
                                <FileDrop
                                    name="medical_certificate"
                                    label="Medical certificate"
                                    file={form.data.medical_certificate}
                                    error={form.errors.medical_certificate}
                                    onPick={(file) =>
                                        form.setData(
                                            'medical_certificate',
                                            file,
                                        )
                                    }
                                />
                                <FileDrop
                                    name="logbook"
                                    label="Logbook summary page"
                                    file={form.data.logbook}
                                    error={form.errors.logbook}
                                    onPick={(file) =>
                                        form.setData('logbook', file)
                                    }
                                />
                                <FileDrop
                                    name="identity_document"
                                    label="Identity document (optional)"
                                    file={form.data.identity_document}
                                    error={form.errors.identity_document}
                                    onPick={(file) =>
                                        form.setData('identity_document', file)
                                    }
                                />
                            </div>
                        </section>

                        <div className="flex flex-wrap items-center justify-between gap-6">
                            <div>
                                <p className="text-[14px] text-muted-foreground">
                                    Your application is checked automatically,
                                    then reviewed by an inspector.
                                </p>
                                {form.progress && (
                                    <p className="mt-1 text-[13px] text-muted-foreground">
                                        Uploading… {Math.round(percent)}%
                                    </p>
                                )}
                            </div>
                            <Button
                                type="submit"
                                size="lg"
                                disabled={form.processing}
                            >
                                Submit application
                            </Button>
                        </div>
                    </form>
                </div>
            </main>
        </>
    );
}

function SectionHeading({ title, helper }: { title: string; helper: string }) {
    return (
        <div>
            <h2 className="text-[18px] leading-7 font-semibold">{title}</h2>
            <p className="mt-1 text-[14px] leading-5 text-muted-foreground">
                {helper}
            </p>
        </div>
    );
}

function Field({
    id,
    label,
    error,
    children,
}: {
    id: string;
    label: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {error && <p className="text-[13px] text-destructive">{error}</p>}
        </div>
    );
}

function HoursField({
    id,
    label,
    value,
    error,
    onChange,
}: {
    id: string;
    label: string;
    value: string;
    error?: string;
    onChange: (value: string) => void;
}) {
    return (
        <Field id={id} label={label} error={error}>
            <Input
                id={id}
                name={id}
                type="number"
                min="0"
                max="20000"
                step="0.1"
                inputMode="decimal"
                value={value}
                onChange={(event) => onChange(event.target.value)}
                aria-invalid={Boolean(error)}
                className={controlClass}
            />
        </Field>
    );
}

function FileDrop({
    name,
    label,
    file,
    error,
    onPick,
}: {
    name: string;
    label: string;
    file: File | null;
    error?: string;
    onPick: (file: File | null) => void;
}) {
    return (
        <div className="grid gap-2">
            <label className="flex h-16 cursor-pointer items-center gap-3 rounded-xl bg-muted px-4">
                <Upload className="size-4 shrink-0 text-muted-foreground" />
                <span className="min-w-0">
                    <span className="block text-[15px] leading-5">{label}</span>
                    <span className="block truncate text-[13px] text-muted-foreground">
                        {file ? file.name : 'Choose a file'}
                    </span>
                </span>
                <input
                    type="file"
                    name={name}
                    accept=".pdf,.png,.jpg,.jpeg"
                    className="sr-only"
                    onChange={(event) =>
                        onPick(event.target.files?.[0] ?? null)
                    }
                />
            </label>
            {error && <p className="text-[13px] text-destructive">{error}</p>}
        </div>
    );
}
