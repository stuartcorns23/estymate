<?php

namespace App\Notifications;

use App\Enums\BusinessRole;
use App\Models\BusinessInvitation;
use App\Support\SystemEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BusinessInvitationNotification extends Notification
{
    use Queueable;

    public function __construct(public BusinessInvitation $invitation) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $business = $this->invitation->business;

        $app = config('app.name');
        $role = $this->invitation->role === BusinessRole::Admin ? 'an admin' : 'a team member';

        return SystemEmail::make(
            subject: "You've been invited to join {$business->name}",
            heading: "Join {$business->name} on {$app}",
            lines: [
                "You've been invited to join {$business->name} on {$app} as {$role}, to help create and send estimates and invoices.",
                "To accept, log in or create an account with this email address ({$this->invitation->email}), then accept the invitation.",
            ],
            buttonLabel: 'Accept invitation',
            url: route('invitations.accept', $this->invitation->token),
            after: ["If you weren't expecting this invitation, you can ignore this email."],
            preheader: "You've been invited to join {$business->name} on {$app}.",
        );
    }
}
