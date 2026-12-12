import { Form, Head, usePage } from '@inertiajs/react';
import { Link } from '@inertiajs/react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/delete-user';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/profile';
import type { SharedUser } from '@/types/avco';
import { send } from '@/routes/verification';

const TIMEZONE_OPTIONS = [
    'Africa/Nairobi',
    'Africa/Johannesburg',
    'Africa/Cairo',
    'UTC',
    'Europe/London',
    'Europe/Paris',
    'America/New_York',
    'America/Chicago',
    'America/Los_Angeles',
    'Asia/Dubai',
    'Asia/Singapore',
    'Australia/Sydney',
];

type PageProps = {
    auth: { user: SharedUser & { email_verified_at: string | null } };
};

export default function Profile({
    mustVerifyEmail,
    status,
}: {
    mustVerifyEmail: boolean;
    status?: string;
}) {
    const { auth } = usePage<PageProps>().props;
    const user = auth.user;

    return (
        <>
            <Head title="Profile settings" />

            <h1 className="sr-only">Profile settings</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Profile"
                    description="Your account details for licence applications and notifications"
                />

                <p className="text-[14px] text-muted-foreground">
                    Role:{' '}
                    <span className="inline-flex items-center rounded-full bg-muted px-2.5 py-0.5 font-medium text-foreground">
                        {user.role_label}
                    </span>
                </p>

                <Form
                    {...ProfileController.update.form()}
                    options={{
                        preserveScroll: true,
                    }}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="name">Name</Label>

                                <Input
                                    id="name"
                                    className="mt-1 block w-full"
                                    defaultValue={user.name}
                                    name="name"
                                    required
                                    autoComplete="name"
                                    placeholder="Full name"
                                />

                                <InputError
                                    className="mt-2"
                                    message={errors.name}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email">Email address</Label>

                                <Input
                                    id="email"
                                    type="email"
                                    className="mt-1 block w-full"
                                    defaultValue={user.email}
                                    name="email"
                                    required
                                    autoComplete="username"
                                    placeholder="Email address"
                                />

                                <InputError
                                    className="mt-2"
                                    message={errors.email}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="phone">Phone</Label>
                                <Input
                                    id="phone"
                                    name="phone"
                                    defaultValue={user.phone ?? ''}
                                    placeholder="+254 700 000000"
                                />
                                <InputError message={errors.phone} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="organization">
                                    Organisation
                                </Label>
                                <Input
                                    id="organization"
                                    name="organization"
                                    defaultValue={user.organization ?? ''}
                                    placeholder="Flying club / ATO / Authority unit"
                                />
                                <p className="text-[13px] text-muted-foreground">
                                    Flying club / ATO / Authority unit
                                </p>
                                <InputError message={errors.organization} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="licence_reference">
                                    Licence reference
                                </Label>
                                <Input
                                    id="licence_reference"
                                    name="licence_reference"
                                    defaultValue={user.licence_reference ?? ''}
                                    placeholder="KCAA licence, AME or inspector reference"
                                />
                                <p className="text-[13px] text-muted-foreground">
                                    KCAA licence, AME or inspector reference
                                </p>
                                <InputError
                                    message={errors.licence_reference}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="timezone">Timezone</Label>
                                <select
                                    id="timezone"
                                    name="timezone"
                                    defaultValue={user.timezone}
                                    className="h-10 w-full rounded-md border border-input bg-background px-3 text-[14px]"
                                    required
                                >
                                    {TIMEZONE_OPTIONS.map((zone) => (
                                        <option key={zone} value={zone}>
                                            {zone}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.timezone} />
                            </div>

                            <p className="flex items-center gap-2">
                                <Checkbox
                                    id="email_notifications"
                                    name="email_notifications"
                                    defaultChecked={user.email_notifications}
                                    value="1"
                                />
                                <Label htmlFor="email_notifications">
                                    Email notifications for application updates
                                </Label>
                            </p>
                            <InputError message={errors.email_notifications} />

                            {mustVerifyEmail &&
                                user.email_verified_at === null && (
                                    <div>
                                        <p className="-mt-4 text-sm text-muted-foreground">
                                            Your email address is unverified.{' '}
                                            <Link
                                                href={send()}
                                                as="button"
                                                className="text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current!"
                                            >
                                                Click here to re-send the
                                                verification email.
                                            </Link>
                                        </p>

                                        {status ===
                                            'verification-link-sent' && (
                                            <div className="mt-2 text-sm font-medium text-green-600">
                                                A new verification link has been
                                                sent to your email address.
                                            </div>
                                        )}
                                    </div>
                                )}

                            <div className="flex items-center gap-4">
                                <Button
                                    disabled={processing}
                                    data-test="update-profile-button"
                                    loading={processing}
                                    loadingText="Saving…"
                                    className="min-h-11 w-full sm:w-auto"
                                >
                                    Save
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>

            <DeleteUser />
        </>
    );
}

Profile.layout = {
    breadcrumbs: [
        {
            title: 'Profile settings',
            href: edit(),
        },
    ],
};
