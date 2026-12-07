<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Passkeys\Passkey;

class PasskeyController extends Controller
{
    /**
     * Show the passkeys the user can sign in with.
     *
     * Adding and removing passkeys goes through the routes of the
     * laravel/passkeys package, which ask for a recent password
     * (or passkey) confirmation, as this page does.
     */
    public function index(Request $request): Response
    {
        return Inertia::render('settings/passkeys', [
            'passkeys' => $request->user()->passkeys()->latest()->get()
                ->map(fn (Passkey $passkey) => [
                    'id' => $passkey->id,
                    'name' => $passkey->name,
                    'authenticator' => $passkey->authenticator,
                    'created_at' => $passkey->created_at?->toIso8601String(),
                    'last_used_at' => $passkey->last_used_at?->toIso8601String(),
                ]),
            'status' => $request->session()->get('status'),
        ]);
    }
}
