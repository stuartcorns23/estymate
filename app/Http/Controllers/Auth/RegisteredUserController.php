<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\TrialCode;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    /**
     * Show the registration page.
     */
    public function create(Request $request): Response
    {
        // A shared sign-up link such as /register?code=LAUNCH60 fills in the trial code.
        $code = TrialCode::findByCode($request->query('code'));

        return Inertia::render('auth/register', [
            'trialCode' => $code && ! $code->problem() ? [
                'code' => $code->code,
                'plan' => $code->planModel()->name,
                'days' => $code->trial_days,
            ] : null,
        ]);
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|lowercase|email|max:255|unique:'.User::class,
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'trial_code' => 'nullable|string|max:50',
        ]);

        // Check the code now so a typo is caught, and use it when they set up their business.
        $trialCode = filled($request->trial_code) ? TrialCode::findUsable($request->trial_code, 'trial_code') : null;

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ]);

        event(new Registered($user));

        Auth::login($user);

        if ($trialCode) {
            $request->session()->put('trial_code', $trialCode->code);
        }

        // Invited users come back to their invitation link; everyone else sets up a business next.
        return redirect()->intended(route('dashboard', absolute: false));
    }
}
