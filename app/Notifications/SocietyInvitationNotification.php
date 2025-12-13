<?php

namespace App\Notifications;

use App\Models\Society;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SocietyInvitationNotification extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(
        public Society $society,
        public $inviter // The user who sent the invite (executive/founder)
    )
    {
        //
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $acceptUrl = url("/societies/{$this->society->id}/accept-invite"); 
        // In your Next.js app, create a page/route that handles this URL
        // It should call your API to confirm membership (we'll implement later if needed)

        return (new MailMessage)
            ->subject("You've been invited to join {$this->society->name}")
            ->greeting("Hello {$notifiable->name},")
            ->line("{$this->inviter->name} has invited you to join the cooperative society **{$this->society->name}**.")
            ->line($this->society->description ? "Description: " . strip_tags($this->society->description) : '')
            ->action('Accept Invitation', $acceptUrl)
            ->line('Once you accept, you’ll be able to contribute and participate in payouts.')
            ->line('If you did not expect this invitation, you can safely ignore this email.');
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            // 'society_id' => $this->society->id,
            // 'society_name' => $this->society->name,
            // 'inviter_name' => $this->inviter->name,
        ];
    }
}
