<?php

namespace App\Notifications;

use App\Models\Society;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LatePenaltyNotification extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(
        public Society $society,
        public $amount,
        public Carbon $dueDate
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
            ->subject("Late Penalty Applied – {$this->society->name}")
            ->line("A late penalty of **{$this->amount}** has been applied to your account.")
            ->line("This is because your contribution for the period ending **{$this->dueDate->format('F j, Y')}** was not received on time.")
            ->line("Please log your contribution as soon as possible to avoid further penalties.")
            ->action('View Ledger', url("/dashboard/societies/{$this->society->id}/ledger"))
            ->line('Thank you for your commitment to the cooperative.');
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
