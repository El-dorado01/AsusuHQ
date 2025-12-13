<?php

namespace App\Notifications;

use App\Models\Society;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ContributionReminderNotification extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(
        public Society $society,
        public Carbon $dueDate,
        public $amount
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
            ->subject("Reminder: Your {$this->society->name} Contribution is Due Soon")
            ->greeting("Hello {$notifiable->name},")
            ->line("This is a friendly reminder that your contribution to **{$this->society->name}** is due in **3 days**.")
            ->line("**Due Date:** {$this->dueDate->format('l, F j, Y')} (end of period)")
            ->line("**Amount:** {$this->amount}")
            ->action('Log Contribution', url("/dashboard/societies/{$this->society->id}"))
            ->line('Logging your contribution on time helps avoid late penalties.')
            ->line('Thank you for your commitment to the cooperative!');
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
