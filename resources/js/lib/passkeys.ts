import { PasskeyExistsError, ServerError, UserCancelledError, type PasskeyError } from '@laravel/passkeys';

/**
 * Passkey helpers. A passkey lets someone sign in with Face ID, Touch ID,
 * a fingerprint or their device PIN instead of their password.
 */

const ON_THIS_DEVICE = 'estymate.passkey-on-device';
const PROMPT_DISMISSED = 'estymate.passkey-prompt-dismissed';

/** A sensible default name for a passkey made on this device. */
export function guessDeviceName(): string {
    const ua = navigator.userAgent;

    if (/iPhone/.test(ua)) return 'iPhone';
    if (/iPad/.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1)) return 'iPad';
    if (/Android/.test(ua)) return /Mobile/.test(ua) ? 'Android phone' : 'Android tablet';
    if (/Macintosh/.test(ua)) return 'Mac';
    if (/Windows/.test(ua)) return 'Windows PC';
    if (/CrOS/.test(ua)) return 'Chromebook';
    if (/Linux/.test(ua)) return 'Linux computer';

    return 'My device';
}

/** Whether this device can unlock a passkey with Face ID, Touch ID, a fingerprint or a PIN. */
export async function hasBuiltInBiometrics(): Promise<boolean> {
    if (typeof window === 'undefined' || !window.PublicKeyCredential?.isUserVerifyingPlatformAuthenticatorAvailable) {
        return false;
    }

    try {
        return await window.PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable();
    } catch {
        return false;
    }
}

/** Phones and tablets: a touch screen is the main pointer. */
export function isTouchDevice(): boolean {
    return typeof window !== 'undefined' && window.matchMedia('(pointer: coarse)').matches;
}

export function rememberPasskeyOnThisDevice() {
    try {
        localStorage.setItem(ON_THIS_DEVICE, '1');
    } catch {
        // Private browsing can block storage; the prompt may just show again.
    }
}

export function dismissPasskeyPrompt() {
    try {
        localStorage.setItem(PROMPT_DISMISSED, '1');
    } catch {
        // As above.
    }
}

export function shouldOfferPasskeyPrompt(): boolean {
    try {
        return !localStorage.getItem(ON_THIS_DEVICE) && !localStorage.getItem(PROMPT_DISMISSED);
    } catch {
        return false;
    }
}

/** Plain-English messages for the errors the passkeys client can throw. */
export function passkeyErrorMessage(error: PasskeyError | null): string | null {
    if (!error) return null;

    if (error instanceof UserCancelledError) return null;
    if (error instanceof PasskeyExistsError) return 'This device already has a passkey for your account.';
    if (error instanceof ServerError && error.status === 423) return 'Please confirm your password first.';
    if (error instanceof ServerError && error.status === 419) return 'This page has expired. Please refresh and try again.';
    if (error instanceof ServerError && error.status === 429) return 'Too many attempts. Please wait a minute and try again.';

    return error.message || 'Something went wrong with the passkey. Please try again.';
}
