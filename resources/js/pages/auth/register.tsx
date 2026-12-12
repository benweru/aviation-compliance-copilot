import { Form, Head } from '@inertiajs/react';
import {
    OauthButtons,
    type OauthProviders,
} from '@/components/avco/oauth-buttons';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { login } from '@/routes';
import { store } from '@/routes/register';

type Props = {
    passwordRules: string;
    oauthProviders?: OauthProviders;
};

export default function Register({ oauthProviders }: Props) {
    return (
        <>
            <Head title="Create account" />

            <Form
                {...store.form()}
                resetOnSuccess={['password', 'password_confirmation']}
                className="avco-enter flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-6">
                            <div className="grid gap-2">
                                <Label htmlFor="name">Name</Label>
                                <Input
                                    id="name"
                                    type="text"
                                    name="name"
                                    required
                                    autoFocus
                                    autoComplete="name"
                                    placeholder="Your name"
                                    className="avco-field-ring h-11 min-h-11"
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email">Email address</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    name="email"
                                    required
                                    autoComplete="email"
                                    placeholder="email@example.com"
                                    className="avco-field-ring h-11 min-h-11"
                                />
                                <InputError message={errors.email} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password">Password</Label>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    required
                                    autoComplete="new-password"
                                    placeholder="Password"
                                    className="avco-field-ring h-11 min-h-11"
                                />
                                <InputError message={errors.password} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation">
                                    Confirm password
                                </Label>
                                <PasswordInput
                                    id="password_confirmation"
                                    name="password_confirmation"
                                    required
                                    autoComplete="new-password"
                                    placeholder="Confirm password"
                                    className="avco-field-ring h-11 min-h-11"
                                />
                                <InputError
                                    message={errors.password_confirmation}
                                />
                            </div>

                            <Button
                                type="submit"
                                className="avco-btn avco-btn-primary mt-2 h-11 min-h-11 w-full"
                                disabled={processing}
                                data-test="register-button"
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
                                        Create account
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
                                        Create account
                                    </span>
                                </span>
                            </Button>
                        </div>
                    </>
                )}
            </Form>

            <OauthButtons oauthProviders={oauthProviders} />

            <p className="text-center text-sm text-muted-foreground">
                Already have an account?{' '}
                <TextLink href={login.url()}>Log in</TextLink>
            </p>
        </>
    );
}

Register.layout = {
    title: 'Create your AvCo account',
    description: 'Aviation compliance co-pilot · Personnel licensing',
};
