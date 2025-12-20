<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\UserProfile;
use App\Models\User;

class UserProfileSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::all();

        foreach ($users as $user) {
            UserProfile::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'bio' => fake()->paragraph(),
                    'avatar' => 'avatars/demo-' . $user->id . '.jpg', // fake path
                    'birth_date' => fake()->date(),
                    'gender' => fake()->randomElement(['male', 'female', 'other']),
                    'location' => fake()->city() . ', ' . fake()->country(),
                    'occupation' => fake()->jobTitle(),
                    'website' => 'https://example.com',
                ]
            );
        }

        // Optional: Ensure founder and co-founder have nice avatars
        UserProfile::updateOrCreate(
            ['user_id' => 2], // assuming founder is user ID 2
            ['avatar' => 'avatars/founder.jpg']
        );

        UserProfile::updateOrCreate(
            ['user_id' => 3], // co-founder
            ['avatar' => 'avatars/cofounder.jpg']
        );
    }
}