import { Form, Head } from '@inertiajs/react';
import { OauthButtons } from '@/components/avco/oauth-buttons';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import PasskeyVerify from '@/components/passkey-verify';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { register } from '@/routes';
import { store } from '@/routes/login';

type Props = {
    status?: string;
    canResetPassword: boolean;
    demoLogins?: boolean;
    oauthProviders?: {
        google: boolean;
        github: boolean;
    };
};

export default function Login({ status, demoLogins, oauthProviders }: Props) {
    return (
        <>
            <Head title="Log in" />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="avco-enter flex flex-col gap-6"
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
                                    className="avco-field-ring h-11 min-h-11"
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
                                    className="avco-field-ring h-11 min-h-11"
                                />
                                <InputError message={errors.password} />
                            </div>

                            <div className="flex items-center space-x-3">
                                <Checkbox id="remember" name="remember" />
                                <Label htmlFor="remember">Remember me</Label>
                            </div>

                            <Button
                                type="submit"
                                className="avco-btn avco-btn-primary mt-4 h-11 min-h-11 w-full"
                                disabled={processing}
                                data-test="login-button"
                            >
                                <span className="avco-loading-btn__stack w-full">
                                    <span
                                        className={
                                            processing
                                                ? 'avco-loading-btn__idle avco-loading-btn__idle--hidden'
                                                : 'avco-loading-btn__idle'
                                        }
                                        aria-hidden={processing}
                                    >
                                        Log in
                                    </span>
                                    <span
                                        className={
                                            processing
                                                ? 'avco-loading-btn__busy'
                                                : 'avco-loading-btn__busy avco-loading-btn__busy--hidden'
                                        }
                                        aria-hidden={!processing}
                                    >
                                        <span className="avco-spinner-ring" />
                                        Log in
                                    </span>
                                </span>
                            </Button>
                        </div>
                    </>
                )}
            </Form>

            <OauthButtons oauthProviders={oauthProviders}>
                <PasskeyVerify showSeparator={false} />
            </OauthButtons>

            <p className="text-center text-sm text-muted-foreground">
                New here?{' '}
                <TextLink href={register.url()}>Create an account</TextLink>
            </p>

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
