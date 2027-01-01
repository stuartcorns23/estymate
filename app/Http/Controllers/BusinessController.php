<?php

namespace App\Http\Controllers;

use App\Actions\CreateBusiness;
use App\Http\Requests\BusinessRequest;
use App\Models\BusinessInvitation;
use App\Models\TrialCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class BusinessController extends Controller
{
    /**
     * Show the page for setting up a new business.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('businesses/create', [
            'invitations' => BusinessInvitation::with('business:id,name')
                ->where('email', $request->user()->email)
                ->get()
                ->map(fn (BusinessInvitation $invitation) => [
                    'business' => $invitation->business->name,
                    'role' => $invitation->role,
                    'url' => route('invitations.accept', $invitation->token),
                ]),
        ]);
    }

    /**
     * Create a business owned by the current user.
     */
    public function store(BusinessRequest $request, CreateBusiness $createBusiness): RedirectResponse
    {
        $business = $createBusiness->handle($request->user(), $request->validated());

        // A trial code given at sign-up goes on their first business. If it has run out since, they get the normal trial.
        if ($code = $request->session()->pull('trial_code')) {
            try {
                TrialCode::findUsable($code)->redeem($business);
            } catch (ValidationException) {
                //
            }
        }

        return to_route('dashboard');
    }
}
