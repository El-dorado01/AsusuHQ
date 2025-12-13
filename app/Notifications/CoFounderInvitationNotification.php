<?php

namespace App\Notifications;

use App\Models\Society;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CoFounderInvitationNotification extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(
        public Society $society,
        public $founder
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
        $acceptUrl = url("/societies/{$this->society->id}/accept-co-founder");

        return (new MailMessage)
            ->subject("You're invited to be Co-Founder of {$this->society->name}")
            ->greeting("Hello {$notifiable->name},")
            ->line("{$this->founder->name} has invited you to be the **co-founder** of **{$this->society->name}**.")
            ->line('As co-founder, you will have full administrative rights and the society can be verified and activated.')
            ->action('Accept Co-Founder Role', $acceptUrl)
            ->line('This is an important role. Once accepted, the society will be ready for members and contributions.')
            ->line('If you do not wish to accept, you can ignore this email.');
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            //
        ];
    }
}
