import { Head, useForm } from '@inertiajs/react';
import { UnexpectedResponseError } from '@laravel/passkeys';
import { usePasskeyVerify } from '@laravel/passkeys/react';
import { Fingerprint, LoaderCircle } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { passkeyErrorMessage, rememberPasskeyOnThisDevice } from '@/lib/passkeys';

interface LoginForm {
    email: string;
    password: string;
    remember: boolean;
}

interface LoginProps {
    status?: string;
    canResetPassword: boolean;
}

export default function Login({ status, canResetPassword }: LoginProps) {
    const { data, setData, post, processing, errors, reset } = useForm<LoginForm>({
        email: '',
        password: '',
        remember: false,
    });

    // Passkeys: Face ID, Touch ID, fingerprint or device PIN. With autofill,
    // saved passkeys also show in the email field's suggestions.
    const passkey = usePasskeyVerify({
        autofill: true,
        remember: data.remember,
        onSuccess: (response) => {
            rememberPasskeyOnThisDevice();
            window.location.href = response.redirect ?? route('dashboard');
        },
        onError: (error) => {
            // Already signed in, for example in another tab.
            if (error instanceof UnexpectedResponseError && error.redirected) {
                window.location.href = error.url;
            }
        },
    });

    // Autofill starts on page load; only show errors once the button is pressed.
    const [passkeyPressed, setPasskeyPressed] = useState(false);
    const passkeyError = passkeyPressed ? passkeyErrorMessage(passkey.errorInstance) : null;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('login'), {
            onFinish: () => reset('password'),
        });
    };

    return (
        <AuthLayout title="Log in to your account" description="Enter your email and password below to log in">
            <Head title="Log in" />

            <form className="flex flex-col gap-6" onSubmit={submit}>
                <div className="grid gap-6">
                    <div className="grid gap-2">
                        <Label htmlFor="email">Email address</Label>
                        <Input
                            id="email"
                            type="email"
                            required
                            autoFocus
                            tabIndex={1}
                            autoComplete="email webauthn"
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            placeholder="email@example.com"
                        />
                        <InputError message={errors.email} />
                    </div>

                    <div className="grid gap-2">
                        <div className="flex items-center">
                            <Label htmlFor="password">Password</Label>
                            {canResetPassword && (
                                <TextLink href={route('password.request')} className="ml-auto text-sm" tabIndex={5}>
                                    Forgot password?
                                </TextLink>
                            )}
                        </div>
                        <Input
                            id="password"
                            type="password"
                            required
                            tabIndex={2}
                            autoComplete="current-password"
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            placeholder="Password"
                        />
                        <InputError message={errors.password} />
                    </div>

                    <div className="flex items-center space-x-3">
                        <Checkbox
                            id="remember"
                            name="remember"
                            tabIndex={3}
                            checked={data.remember}
                            onCheckedChange={(checked) => setData('remember', checked === true)}
                        />
                        <Label htmlFor="remember">Remember me</Label>
                    </div>

                    <Button type="submit" className="mt-4 w-full" tabIndex={4} disabled={processing}>
                        {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                        Log in
                    </Button>

                    {passkey.isSupported && (
                        <div className="grid gap-2">
                            <div className="text-muted-foreground flex items-center gap-3 text-xs uppercase">
                                <span className="bg-border h-px flex-1" />
                                or
                                <span className="bg-border h-px flex-1" />
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                className="w-full"
                                onClick={() => {
                                    setPasskeyPressed(true);
                                    void passkey.verify();
                                }}
                                disabled={passkey.isLoading}
                            >
                                {passkey.isLoading ? <LoaderCircle className="h-4 w-4 animate-spin" /> : <Fingerprint className="h-4 w-4" />}
                                Sign in with a passkey
                            </Button>
                            <p className="text-muted-foreground text-center text-xs">Use Face ID, Touch ID, your fingerprint or your device PIN.</p>
                            <InputError message={passkeyError ?? undefined} className="text-center" />
                        </div>
                    )}
                </div>

                <div className="text-muted-foreground text-center text-sm">
                    Don't have an account?{' '}
                    <TextLink href={route('register')} tabIndex={5}>
                        Sign up
                    </TextLink>
                </div>
            </form>

            {status && <div className="mb-4 text-center text-sm font-medium text-green-600">{status}</div>}
        </AuthLayout>
    );
}
