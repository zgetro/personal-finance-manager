<?php

namespace App\Notifications;

use App\Models\HouseholdInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class HouseholdInvitationNotification extends Notification
{
    use Queueable;

    public function __construct(public HouseholdInvitation $invitation) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $invitation = $this->invitation;
        $household = $invitation->household;

        return (new MailMessage)
            ->subject('You have been invited to join '.$household->name)
            ->greeting('Hello!')
            ->line('You have been invited to join the "'.$household->name.'" household on '.config('app.name').'.')
            ->action('Accept invitation', route('invitations.accept', $invitation->token))
            ->line('This invitation expires on '.$invitation->expires_at?->format('d M Y').'.')
            ->line('If you were not expecting this invitation, you can ignore this email.');
    }
}
