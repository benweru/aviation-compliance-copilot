import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';
import PasskeyVerify from '@/components/passkey-verify';

type Props = {
    status?: string;
    canResetPassword: boolean;
    demoLogins?: boolean;
};

export default function Login({ status, demoLogins }: Props) {
    return (
        <>
            <Head title="Log in" />

            <PasskeyVerify />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-6"
                onKeyDown={(event) => {
                    if (event.key !== 'Enter' || event.defaultPrevented) {
                        return;
                    }
                    const target = event.target;
                    if (
                        target instanceof HTMLInputElement &&
                        target.type === 'email'
                    ) {
                        const submitButton = event.currentTarget.querySelector(
                            '[data-test="login-button"]',
                        );
                        if (
                            submitButton instanceof HTMLButtonElement &&
                            !submitButton.disabled
                        ) {
                            event.preventDefault();
                            event.currentTarget.requestSubmit(submitButton);
                        }
                    }
                }}
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-6">
                            <div className="grid gap-2">
                                <Label htmlFor="email">Email address</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    name="email"
                                    required
                                    autoFocus
                                    autoComplete="username email"
                                    placeholder="email@example.com"
                                />
                                <InputError message={errors.email} />
                            </div>

                            <div className="grid gap-2">
                                <div className="flex items-center">
                                    <Label htmlFor="password">Password</Label>
                                </div>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    required
                                    autoComplete="current-password"
                                    placeholder="Password"
                                />
                                <InputError message={errors.password} />
                            </div>

                            <div className="flex items-center space-x-3">
                                <Checkbox id="remember" name="remember" />
                                <Label htmlFor="remember">Remember me</Label>
                            </div>

                            <Button
                                type="submit"
                                className="mt-4 w-full"
                                disabled={processing}
                                data-test="login-button"
                            >
                                {processing && <Spinner />}
                                Log in
                            </Button>
                        </div>
                    </>
                )}
            </Form>

            {demoLogins && (
                <p className="text-center text-[13px] leading-5 text-muted-foreground">
                    Demo accounts (synthetic data only): applicant@avco.test,
                    inspector@avco.test, admin@avco.test. Password: password
                </p>
            )}

            {status && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">
                    {status}
                </div>
            )}
        </>
    );
}

Login.layout = {
    title: 'Sign in to AvCo',
    description: 'Aviation compliance co-pilot · Personnel licensing',
};
