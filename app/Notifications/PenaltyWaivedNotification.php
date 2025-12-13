<?php

namespace App\Notifications;

use App\Models\Society;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PenaltyWaivedNotification extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(
        public Society $society,
        public $amount,
        public $reason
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
        return (new MailMessage)
            ->subject("Penalty Waived – {$this->society->name}")
            ->line("Good news! Your late penalty of **{$this->amount}** has been waived by an executive.")
            ->line("Reason: {$this->reason}")
            ->action('View Ledger', url("/dashboard/societies/{$this->society->id}/ledger"))
            ->line('Thank you for your participation in the cooperative.');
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
