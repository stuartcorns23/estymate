// Components
import { Head, useForm } from '@inertiajs/react';
import { usePasskeyVerify } from '@laravel/passkeys/react';
import { Fingerprint, LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { passkeyErrorMessage } from '@/lib/passkeys';

export default function ConfirmPassword() {
    const { data, setData, post, processing, errors, reset } = useForm({
        password: '',
    });

    // Someone who signs in with a passkey can confirm with it too.
    const passkey = usePasskeyVerify({
        routes: { options: route('passkey.confirm-options'), submit: route('passkey.confirm') },
        onSuccess: (response) => {
            window.location.href = response.redirect ?? route('dashboard');
        },
    });

    const passkeyError = passkeyErrorMessage(passkey.errorInstance);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        post(route('password.confirm'), {
            onFinish: () => reset('password'),
        });
    };

    return (
        <AuthLayout
            title="Confirm your password"
            description="This is a secure area of the application. Please confirm your password before continuing."
        >
            <Head title="Confirm password" />

            <form onSubmit={submit}>
                <div className="space-y-6">
                    <div className="grid gap-2">
                        <Label htmlFor="password">Password</Label>
                        <Input
                            id="password"
                            type="password"
                            name="password"
                            placeholder="Password"
                            autoComplete="current-password"
                            value={data.password}
                            autoFocus
                            onChange={(e) => setData('password', e.target.value)}
                        />

                        <InputError message={errors.password} />
                    </div>

                    <div className="flex items-center">
                        <Button className="w-full" disabled={processing}>
                            {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                            Confirm password
                        </Button>
                    </div>

                    {passkey.isSupported && (
                        <div className="grid gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                className="w-full"
                                onClick={() => void passkey.verify()}
                                disabled={passkey.isLoading}
                            >
                                {passkey.isLoading ? <LoaderCircle className="h-4 w-4 animate-spin" /> : <Fingerprint className="h-4 w-4" />}
                                Confirm with a passkey
                            </Button>
                            <InputError message={passkeyError ?? undefined} className="text-center" />
                        </div>
                    )}
                </div>
            </form>
        </AuthLayout>
    );
}
