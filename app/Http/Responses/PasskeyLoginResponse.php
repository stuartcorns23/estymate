<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse as PasskeyLoginResponseContract;

class PasskeyLoginResponse implements PasskeyLoginResponseContract
{
    /**
     * Signing in with a passkey checks the person with Face ID, Touch ID,
     * a fingerprint or the device PIN, so it also counts as a fresh
     * password confirmation, like a password login does.
     */
    public function toResponse($request)
    {
        $request->session()->passwordConfirmed();

        $redirect = redirect()->intended(config('passkeys.redirect', '/dashboard'));

        if ($request->wantsJson()) {
            return new JsonResponse(['redirect' => $redirect->getTargetUrl()]);
        }

        return $redirect;
    }
}
