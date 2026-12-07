import { Link } from '@inertiajs/react';
import { PasskeyExistsError, ServerError } from '@laravel/passkeys';
import { usePasskeyRegister } from '@laravel/passkeys/react';
import { Fingerprint, LoaderCircle, X } from 'lucide-react';
import { useEffect, useState } from 'react';

import { Button } from '@/components/ui/button';
import {
    dismissPasskeyPrompt,
    guessDeviceName,
    hasBuiltInBiometrics,
    isTouchDevice,
    passkeyErrorMessage,
    rememberPasskeyOnThisDevice,
    shouldOfferPasskeyPrompt,
} from '@/lib/passkeys';

/**
 * A gentle, dismissible card on phones and tablets that offers to set up
 * Face ID / fingerprint sign-in on this device. Shown once per device until
 * a passkey is added here or the card is dismissed.
 */
export function PasskeyPrompt() {
    const [visible, setVisible] = useState(false);
    const [done, setDone] = useState(false);

    useEffect(() => {
        if (!isTouchDevice() || !shouldOfferPasskeyPrompt()) {
            return;
        }

        void hasBuiltInBiometrics().then(setVisible);
    }, []);

    const { register, isLoading, errorInstance } = usePasskeyRegister({
        onSuccess: () => {
            rememberPasskeyOnThisDevice();
            setDone(true);
        },
        onError: (error) => {
            if (error instanceof PasskeyExistsError) {
                rememberPasskeyOnThisDevice();
                setDone(true);
            }
        },
    });

    if (!visible) {
        return null;
    }

    const close = () => {
        if (!done) {
            dismissPasskeyPrompt();
        }
        setVisible(false);
    };

    // Password confirmation has lapsed: the settings page asks for it first.
    const needsConfirmation = errorInstance instanceof ServerError && errorInstance.status === 423;
    const error = needsConfirmation || errorInstance instanceof PasskeyExistsError ? null : passkeyErrorMessage(errorInstance);

    return (
        <section className="bg-card relative flex gap-4 rounded-xl border p-5">
            <Fingerprint className="text-primary mt-0.5 size-6 shrink-0" />
            <div className="min-w-0 flex-1 space-y-3">
                {done ? (
                    <>
                        <p className="font-medium">You're all set</p>
                        <p className="text-muted-foreground text-sm">Next time, tap "Sign in with a passkey" and use Face ID or your fingerprint.</p>
                    </>
                ) : (
                    <>
                        <div>
                            <p className="font-medium">Sign in faster with Face ID or your fingerprint</p>
                            <p className="text-muted-foreground text-sm">Add a passkey to this device and skip typing your password next time.</p>
                        </div>
                        {error && <p className="text-sm text-red-600 dark:text-red-400">{error}</p>}
                        <div className="flex flex-wrap gap-2">
                            {needsConfirmation ? (
                                <Button asChild>
                                    <Link href={route('passkeys.index')}>Set up in settings</Link>
                                </Button>
                            ) : (
                                <Button onClick={() => void register(guessDeviceName())} disabled={isLoading}>
                                    {isLoading && <LoaderCircle className="h-4 w-4 animate-spin" />}
                                    Set it up
                                </Button>
                            )}
                            <Button variant="ghost" onClick={close}>
                                Not now
                            </Button>
                        </div>
                    </>
                )}
            </div>
            <button type="button" onClick={close} className="text-muted-foreground hover:text-foreground absolute top-3 right-3" aria-label="Close">
                <X className="size-4" />
            </button>
        </section>
    );
}
