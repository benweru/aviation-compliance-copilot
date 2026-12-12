import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { store } from '@/routes/login';
import PasskeyVerify from '@/components/passkey-verify';

type Props = {
    status?: string;
    canResetPassword: boolean;
    demoLogins?: boolean;
    oauthProviders?: {
        google: boolean;
        github: boolean;
    };
};

function GoogleIcon() {
    return (
        <svg className="h-4 w-4" viewBox="0 0 24 24" aria-hidden="true">
            <path
                fill="currentColor"
                d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"
            />
            <path
                fill="currentColor"
                d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"
            />
            <path
                fill="currentColor"
                d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"
            />
            <path
                fill="currentColor"
                d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"
            />
        </svg>
    );
}

function GitHubIcon() {
    return (
        <svg className="h-4 w-4" viewBox="0 0 24 24" aria-hidden="true">
            <path
                fill="currentColor"
                d="M12 .297c-6.63 0-12 5.373-12 12 0 5.303 3.438 9.8 8.205 11.385.6.113.82-.258.82-.577 0-.285-.01-1.04-.015-1.985-3.338.724-4.042-1.61-4.042-1.61C4.422 18.07 3.633 17.7 3.633 17.7c-1.087-.744.084-.729.084-.729 1.205.084 1.838 1.236 1.838 1.236 1.07 1.835 2.809 1.305 3.495.998.108-.776.417-1.305.76-1.605-2.665-.3-5.466-1.332-5.466-5.93 0-1.31.465-2.38 1.235-3.22-.135-.303-.54-1.523.105-3.176 0 0 1.005-.322 3.3 1.23.96-.267 1.98-.399 3-.405 1.02.006 2.04.138 3 .405 2.28-1.552 3.285-1.23 3.285-1.23.645 1.653.24 2.873.12 3.176.765.84 1.23 1.91 1.23 3.22 0 4.61-2.805 5.625-5.475 5.92.42.36.81 1.096.81 2.22 0 1.606-.015 2.896-.015 3.286 0 .315.21.69.825.57C20.565 22.092 24 17.592 24 12.297c0-6.627-5.373-12-12-12"
            />
        </svg>
    );
}

export default function Login({ status, demoLogins, oauthProviders }: Props) {
    const oauthEnabled =
        oauthProviders?.google === true || oauthProviders?.github === true;
    return (
        <>
            <Head title="Log in" />

            <PasskeyVerify />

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
                                    className="avco-field-ring"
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
                                    className="avco-field-ring"
                                />
                                <InputError message={errors.password} />
                            </div>

                            <div className="flex items-center space-x-3">
                                <Checkbox id="remember" name="remember" />
                                <Label htmlFor="remember">Remember me</Label>
                            </div>

                            <Button
                                type="submit"
                                className="avco-btn avco-btn-primary mt-4 w-full"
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

            {oauthEnabled && (
                <>
                    <div className="relative my-6">
                        <div className="absolute inset-0 flex items-center">
                            <Separator className="w-full" />
                        </div>
                        <div className="relative flex justify-center text-xs uppercase">
                            <span className="bg-background px-2 text-muted-foreground">
                                or continue with
                            </span>
                        </div>
                    </div>

                    <div className="grid gap-2">
                        {oauthProviders?.google && (
                            <Button
                                variant="outline"
                                className="avco-btn w-full"
                                asChild
                            >
                                <a
                                    href="/auth/google/redirect"
                                    aria-label="Continue with Google"
                                >
                                    <GoogleIcon />
                                    Continue with Google
                                </a>
                            </Button>
                        )}
                        {oauthProviders?.github && (
                            <Button
                                variant="outline"
                                className="avco-btn w-full"
                                asChild
                            >
                                <a
                                    href="/auth/github/redirect"
                                    aria-label="Continue with GitHub"
                                >
                                    <GitHubIcon />
                                    Continue with GitHub
                                </a>
                            </Button>
                        )}
                    </div>
                </>
            )}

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
