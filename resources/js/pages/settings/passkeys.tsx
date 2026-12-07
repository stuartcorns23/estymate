import { Head, router } from '@inertiajs/react';
import { usePasskeyRegister } from '@laravel/passkeys/react';
import { Fingerprint, KeyRound, LoaderCircle } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';

import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { guessDeviceName, passkeyErrorMessage, rememberPasskeyOnThisDevice } from '@/lib/passkeys';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Passkeys',
        href: '/settings/passkeys',
    },
];

interface PasskeyItem {
    id: number;
    name: string;
    authenticator: string | null;
    created_at: string | null;
    last_used_at: string | null;
}

const formatDate = (value: string | null) =>
    value ? new Date(value).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : null;

export default function Passkeys({ passkeys }: { passkeys: PasskeyItem[] }) {
    const [name, setName] = useState('');
    const [added, setAdded] = useState(false);

    useEffect(() => setName(guessDeviceName()), []);

    const { register, isLoading, errorInstance, isSupported } = usePasskeyRegister({
        onSuccess: () => {
            rememberPasskeyOnThisDevice();
            setAdded(true);
            router.reload({ only: ['passkeys'] });
        },
    });

    const error = passkeyErrorMessage(errorInstance);

    const add: FormEventHandler = (e) => {
        e.preventDefault();
        setAdded(false);
        void register(name.trim() || guessDeviceName());
    };

    const remove = (passkey: PasskeyItem) => {
        if (confirm(`Remove the passkey "${passkey.name}"? You won't be able to sign in with it any more.`)) {
            router.delete(route('passkey.destroy', passkey.id), { preserveScroll: true });
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Passkeys" />

            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall
                        title="Sign in with Face ID or fingerprint"
                        description="A passkey lets you sign in with Face ID, Touch ID, your fingerprint or your device PIN instead of your password. Add one on each phone or computer you use."
                    />

                    {isSupported ? (
                        <form onSubmit={add} className="space-y-4">
                            <div className="grid gap-2">
                                <Label htmlFor="passkey-name">Name this device</Label>
                                <Input
                                    id="passkey-name"
                                    value={name}
                                    maxLength={255}
                                    onChange={(e) => setName(e.target.value)}
                                    placeholder="e.g. Work iPhone"
                                />
                                <InputError message={error ?? undefined} />
                            </div>

                            <div className="flex items-center gap-4">
                                <Button disabled={isLoading}>
                                    {isLoading ? <LoaderCircle className="h-4 w-4 animate-spin" /> : <Fingerprint className="h-4 w-4" />}
                                    Add a passkey
                                </Button>
                                {added && <p className="text-sm text-green-600">Passkey added. You can use it next time you sign in.</p>}
                            </div>
                        </form>
                    ) : (
                        <p className="text-muted-foreground text-sm">
                            This browser can't create passkeys. Try the latest Safari, Chrome, Edge or Firefox, or open Estymate on your phone.
                        </p>
                    )}
                </div>

                <div className="space-y-6">
                    <HeadingSmall title="Your passkeys" description="Remove a passkey if you lose or replace the device it's on." />

                    {passkeys.length === 0 ? (
                        <p className="text-muted-foreground text-sm">You haven't added any passkeys yet.</p>
                    ) : (
                        <ul className="divide-y rounded-lg border">
                            {passkeys.map((passkey) => (
                                <li key={passkey.id} className="flex items-center justify-between gap-4 px-4 py-3">
                                    <div className="flex min-w-0 items-center gap-3">
                                        <KeyRound className="text-muted-foreground size-5 shrink-0" />
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-medium">{passkey.name}</p>
                                            <p className="text-muted-foreground text-sm">
                                                {[
                                                    passkey.authenticator,
                                                    passkey.created_at && `Added ${formatDate(passkey.created_at)}`,
                                                    passkey.last_used_at ? `Last used ${formatDate(passkey.last_used_at)}` : 'Not used yet',
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </p>
                                        </div>
                                    </div>
                                    <Button variant="ghost" size="sm" onClick={() => remove(passkey)}>
                                        Remove
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
