<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Society;
use App\Models\SocietySettings;
use App\Models\SocietyLedger;
use App\Models\User;
use App\Notifications\LatePenaltyNotification;
use Carbon\Carbon;

class CalculateLatePenalties extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'penalties:calculate';
   
    /**
     * The console command description.
     *
     * @var string
     */
     protected $description = 'Calculate and apply late penalties for missed contributions';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Starting late penalty calculation...');

        // Only process verified societies with late_fee > 0
        $societies = Society::where('verified', true)
            ->whereHas('settings', function ($q) {
                $q->where('late_fee', '>', 0);
            })
            ->with(['settings', 'members' => function ($q) {
                $q->wherePivot('status', 'active');
            }])
            ->get();

        $totalPenalties = 0;

        foreach ($societies as $society) {
            $settings = $society->settings;
            $lateFee = $settings->late_fee;
            $frequency = $settings->frequency; // weekly, monthly, quarterly
            $expectedAmount = $settings->contribution_amount;

            foreach ($society->members as $member) {
                $user = $member; // Pivot gives User model

                // Determine the last expected contribution date
                $lastExpectedDate = $this->getLastExpectedContributionDate($frequency);

                // Check if user has contributed on or after that date
                $hasContributed = SocietyLedger::where('society_id', $society->id)
                    ->where('user_id', $user->id)
                    ->where('type', 'contribution')
                    ->where('amount', '>=', $expectedAmount) // Full contribution
                    ->whereDate('created_at', '>=', $lastExpectedDate)
                    ->exists();

                if (!$hasContributed) {
                    // Check if penalty already applied for this period
                    $penaltyExists = SocietyLedger::where('society_id', $society->id)
                        ->where('user_id', $user->id)
                        ->where('type', 'penalty')
                        ->where('description', 'like', "%Late penalty for period ending {$lastExpectedDate->format('Y-m-d')}%")
                        ->exists();

                    if (!$penaltyExists) {
                        // Apply penalty
                        SocietyLedger::create([
                            'society_id' => $society->id,
                            'user_id' => $user->id,
                            'type' => 'penalty',
                            'amount' => $lateFee,
                            'description' => "Late penalty for period ending {$lastExpectedDate->format('Y-m-d')} (frequency: {$frequency})",
                        ]);

                        // Notify member
                        $user->notify(new LatePenaltyNotification($society, $lateFee, $lastExpectedDate));

                        $totalPenalties++;
                        $this->info("Penalty applied to {$user->name} in {$society->name}");
                    }
                }
            }
        }

        $this->info("Penalty calculation complete. {$totalPenalties} penalties applied.");
    }

    private function getLastExpectedContributionDate($frequency)
    {
        $now = Carbon::today();

        return match ($frequency) {
            'weekly' => $now->copy()->subWeek()->endOfWeek(), // Sunday
            'monthly' => $now->copy()->subMonth()->endOfMonth(),
            'quarterly' => $now->copy()->subQuarter()->endOfQuarter(),
            default => $now->copy()->subMonth()->endOfMonth(),
        };
    }
}
