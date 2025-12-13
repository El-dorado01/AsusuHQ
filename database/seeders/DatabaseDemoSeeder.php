<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Carbon\Carbon;
use App\Models\User;
use App\Models\Society;
use App\Models\SocietySettings;
use App\Models\SocietyMember;
use App\Models\SocietyDocument;
use App\Models\SocietyLedger;
use App\Models\SocietyRequest;

class DatabaseDemoSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Super Admin
        $superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'admin@asusuhq.com',
            'phone' => '08000000000',
            'password' => Hash::make('password'),
            'is_super_admin' => true,
            'email_verified_at' => now(),
        ]);

        // 2. Regular Users (15 total + super admin = 16)
        $users = collect([
            ['name' => 'Aisha Bello', 'email' => 'aisha@example.com', 'phone' => '08012345678'],
            ['name' => 'Chinedu Okonkwo', 'email' => 'chinedu@example.com', 'phone' => '08023456789'],
            ['name' => 'Fatima Yusuf', 'email' => 'fatima@example.com', 'phone' => '08034567890'],
            ['name' => 'Emeka Okafor', 'email' => 'emeka@example.com', 'phone' => '08045678901'],
            ['name' => 'Grace Adebayo', 'email' => 'grace@example.com', 'phone' => '08056789012'],
            ['name' => 'Ibrahim Musa', 'email' => 'ibrahim@example.com', 'phone' => '08067890123'],
            ['name' => 'Jennifer Nwosu', 'email' => 'jennifer@example.com', 'phone' => '08078901234'],
            ['name' => 'Kehinde Taiwo', 'email' => 'kehinde@example.com', 'phone' => '08089012345'],
            ['name' => 'Lagos Trader', 'email' => 'trader@example.com', 'phone' => '08090123456'],
            ['name' => 'Mercy Ezekiel', 'email' => 'mercy@example.com', 'phone' => '08101234567'],
            ['name' => 'Ngozi Eze', 'email' => 'ngozi@example.com', 'phone' => '08112345678'],
            ['name' => 'Oluwaseun Adeyemi', 'email' => 'seun@example.com', 'phone' => '08123456789'],
            ['name' => 'Peter Obi', 'email' => 'peter@example.com', 'phone' => '08134567890'],
            ['name' => 'Queeneth Udo', 'email' => 'queeneth@example.com', 'phone' => '08145678901'],
            ['name' => 'Rahman Lawal', 'email' => 'rahman@example.com', 'phone' => '08156789012'],
        ])->map(function ($u) {
            return User::create([
                'name' => $u['name'],
                'email' => $u['email'],
                'phone' => $u['phone'],
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ]);
        });

        // 3. Create 10 Societies
        $societyData = [
            ['name' => 'Unity Thrift Cooperative', 'desc' => 'Monthly savings for Lagos professionals', 'amount' => 50000, 'freq' => 'monthly', 'late' => 5000, 'public' => true],
            ['name' => 'Harmony Savings Group', 'desc' => 'Women-led rotating savings', 'amount' => 100000, 'freq' => 'monthly', 'late' => 10000, 'public' => false],
            ['name' => 'Prosperity Circle', 'desc' => 'Traders contribution circle', 'amount' => 20000, 'freq' => 'weekly', 'late' => 2000, 'public' => true],
            ['name' => 'Future Builders Coop', 'desc' => 'Youth investment group', 'amount' => 30000, 'freq' => 'monthly', 'late' => 3000, 'public' => true],
            ['name' => 'Golden Harvest Society', 'desc' => 'Farmers cooperative savings', 'amount' => 75000, 'freq' => 'quarterly', 'late' => 8000, 'public' => false],
            ['name' => 'Diamond Hands Thrift', 'desc' => 'High-discipline savings', 'amount' => 150000, 'freq' => 'monthly', 'late' => 15000, 'public' => false],
            ['name' => 'Victory Savers', 'desc' => 'Church community savings', 'amount' => 25000, 'freq' => 'monthly', 'late' => 2500, 'public' => true],
            ['name' => 'Elite Contributors', 'desc' => 'Premium executive circle', 'amount' => 200000, 'freq' => 'monthly', 'late' => 20000, 'public' => false],
            ['name' => 'Rising Stars Coop', 'desc' => 'Young entrepreneurs network', 'amount' => 40000, 'freq' => 'monthly', 'late' => 4000, 'public' => true],
            ['name' => 'Family First Savings', 'desc' => 'Family-oriented thrift', 'amount' => 60000, 'freq' => 'monthly', 'late' => 6000, 'public' => true],
        ];

        $societies = collect();
        foreach ($societyData as $index => $data) {
            $founder = $users[$index];
            $coFounder = $users[($index + 1) % $users->count()];

            $society = Society::create([
                'name' => $data['name'],
                'description' => $data['desc'],
                'founder_id' => $founder->id,
                'co_founder_id' => $coFounder->id,
                'is_public' => $data['public'],
                'verified' => true,
                'featured' => in_array($index, [0, 2, 6, 8]), // Some featured
                'avatar' => 'societies/demo-avatar-' . ($index + 1) . '.jpg', // Fake path
            ]);

            // Settings
            SocietySettings::create([
                'society_id' => $society->id,
                'contribution_amount' => $data['amount'],
                'frequency' => $data['freq'],
                'payout_cycle' => 'rotating',
                'late_fee' => $data['late'],
                'rotation_queue' => $users->pluck('id')->shuffle()->take(rand(8, 12))->toArray(),
            ]);

            // Founder & Co-founder as executives
            SocietyMember::create(['society_id' => $society->id, 'user_id' => $founder->id, 'role' => 'executive', 'status' => 'active']);
            SocietyMember::create(['society_id' => $society->id, 'user_id' => $coFounder->id, 'role' => 'executive', 'status' => 'active']);

            // Add 5-10 random members
            $memberCount = rand(5, 10);
            $memberUsers = $users->random($memberCount);
            foreach ($memberUsers as $member) {
                if ($member->id !== $founder->id && $member->id !== $coFounder->id) {
                    SocietyMember::create([
                        'society_id' => $society->id,
                        'user_id' => $member->id,
                        'role' => 'member',
                        'status' => 'active',
                    ]);
                }
            }

            // Fake documents
            SocietyDocument::create([
                'society_id' => $society->id,
                'uploaded_by' => $founder->id,
                'type' => 'registration_proof',
                'file_path' => 'society_documents/registration-' . $society->id . '.pdf',
                'description' => 'CAC Registration Certificate',
            ]);

            // Contributions & Ledger
            $allMembers = $society->members()->pluck('user_id');
            foreach ($allMembers as $memberId) {
                $contributions = rand(2, 8);
                for ($i = 0; $i < $contributions; $i++) {
                    SocietyLedger::create([
                        'society_id' => $society->id,
                        'user_id' => $memberId,
                        'type' => 'contribution',
                        'amount' => $data['amount'],
                        'description' => 'Monthly contribution',
                        'created_at' => Carbon::now()->subMonths(rand(1, 12))->addDays(rand(0, 28)),
                    ]);
                }

                // Some penalties (some waived)
                if (rand(0, 3) === 0) {
                    $penalty = SocietyLedger::create([
                        'society_id' => $society->id,
                        'user_id' => $memberId,
                        'type' => 'penalty',
                        'amount' => $data['late'],
                        'description' => 'Late penalty',
                        'created_at' => Carbon::now()->subMonths(rand(1, 6)),
                    ]);

                    if (rand(0, 1)) {
                        $penalty->update([
                            'waived' => true,
                            'waived_by' => $founder->id,
                            'waived_at' => now()->subDays(rand(1, 30)),
                        ]);
                        SocietyLedger::create([
                            'society_id' => $society->id,
                            'user_id' => $memberId,
                            'type' => 'adjustment',
                            'amount' => -$data['late'],
                            'description' => 'Penalty waived by executive',
                        ]);
                    }
                }

                // Some payouts
                if (rand(0, 4) === 0) {
                    SocietyLedger::create([
                        'society_id' => $society->id,
                        'user_id' => $memberId,
                        'type' => 'payout',
                        'amount' => -($data['amount'] * rand(8, 15)),
                        'description' => 'Payout received',
                        'created_at' => Carbon::now()->subMonths(rand(1, 6)),
                    ]);
                }
            }

            // Payout requests
            if (rand(0, 2) === 0) {
                SocietyRequest::create([
                    'society_id' => $society->id,
                    'user_id' => $allMembers->random(),
                    'type' => 'payout',
                    'status' => 'pending',
                    'details' => json_encode(['amount' => $data['amount'] * 10, 'note' => 'My turn']),
                ]);
            }

            $societies->push($society);
        }

        $this->command->info('Demo data seeded successfully!');
        $this->command->info("Super Admin: admin@asusuhq.com / password");
        $this->command->info("All other users: password");
    }
}