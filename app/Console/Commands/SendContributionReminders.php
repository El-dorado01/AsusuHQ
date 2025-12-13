<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Society;
use App\Models\SocietySettings;
use App\Models\SocietyLedger;
use App\Models\User;
use App\Notifications\ContributionReminderNotification;
use Carbon\Carbon;

class SendContributionReminders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'reminders:contributions';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send contribution reminders 3 days before due date';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Starting contribution reminders...');

        $remindersSent = 0;

        // Get all verified societies with active settings
        $societies = Society::where('verified', true)
            ->whereHas('settings')
            ->with(['settings', 'members' => function ($q) {
                $q->wherePivot('status', 'active');
            }])
            ->get();

        $today = Carbon::today();
        $reminderDate = $today->copy()->addDays(3); // Due in 3 days

        foreach ($societies as $society) {
            $settings = $society->settings;
            $frequency = $settings->frequency;
            $expectedAmount = $settings->contribution_amount;

            // Calculate the next due date (end of current period)
            $nextDue = $this->calculateNextDueDate($frequency, $today);

            // Only send if next due is exactly 3 days from now
            if (!$nextDue->isSameDay($reminderDate)) {
                continue;
            }

            foreach ($society->members as $member) {
                $user = $member;

                // Check if user has already contributed for this period
                $hasContributed = SocietyLedger::where('society_id', $society->id)
                    ->where('user_id', $user->id)
                    ->where('type', 'contribution')
                    ->where('amount', '>=', $expectedAmount)
                    ->whereDate('created_at', '>=', $nextDue->copy()->startOf($this->periodUnit($frequency)))
                    ->exists();

                if ($hasContributed) {
                    continue; // No reminder needed
                }

                // Prevent duplicate reminders (check if already sent for this due date)
                $reminderKey = "contribution_reminder_{$society->id}_{$user->id}_{$nextDue->format('Y-m-d')}";
                if (cache($reminderKey)) {
                    continue;
                }

                // Send reminder
                $user->notify(new ContributionReminderNotification($society, $nextDue, $expectedAmount));

                // Mark as sent (expires in 30 days)
                cache([$reminderKey => true], now()->addDays(30));

                $remindersSent++;
                $this->info("Reminder sent to {$user->name} for {$society->name}");
            }
        }

        $this->info("Contribution reminders complete. {$remindersSent} sent.");
    }

    private function calculateNextDueDate($frequency, Carbon $today)
    {
        return match ($frequency) {
            'weekly' => $today->copy()->endOfWeek(), // Sunday
            'monthly' => $today->copy()->endOfMonth(),
            'quarterly' => $today->copy()->endOfQuarter(),
            default => $today->copy()->endOfMonth(),
        };
    }

    private function periodUnit($frequency)
    {
        return match ($frequency) {
            'weekly' => 'week',
            'monthly' => 'month',
            'quarterly' => 'quarter',
            default => 'month',
        };
    }
}
