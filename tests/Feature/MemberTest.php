<?php

use App\Models\User;
use App\Models\Society;
use App\Models\SocietySettings;
use App\Models\SocietyLedger;

/**
 * @property User $founder
 * @property User $member
 * @property Society $society
 */

beforeEach(function () {
    $this->founder = User::factory()->create();
    $this->member = User::factory()->create();
    $this->society = Society::factory()->create([
        'founder_id' => $this->founder->id,
        'verified' => true,
    ]);
    SocietySettings::factory()->create([
        'society_id' => $this->society->id,
        'contribution_amount' => 50000,
    ]);
    $this->society->members()->attach($this->member->id, ['role' => 'member', 'status' => 'active']);
});

it('logs contribution with exact amount', function () {
    $token = $this->member->createToken('test')->plainTextToken;

    $response = $this->withHeader('Authorization', "Bearer $token")
                      ->postJson("/api/societies/{$this->society->id}/contributions", [
                          'amount' => 50000,
                          'date' => now()->format('Y-m-d'),
                      ]);

    $response->assertStatus(201);
    $this->assertDatabaseHas('society_ledgers', [
        'society_id' => $this->society->id,
        'user_id' => $this->member->id,
        'type' => 'contribution',
        'amount' => 50000,
    ]);
});

it('rejects wrong contribution amount', function () {
    $token = $this->member->createToken('test')->plainTextToken;

    $response = $this->withHeader('Authorization', "Bearer $token")
                      ->postJson("/api/societies/{$this->society->id}/contributions", [
                          'amount' => 40000,
                          'date' => now()->format('Y-m-d'),
                      ]);

    $response->assertStatus(422)
             ->assertJsonValidationErrors(['amount']);
});

it('shows personal ledger', function () {
    SocietyLedger::factory()->count(3)->create([
        'society_id' => $this->society->id,
        'user_id' => $this->member->id,
    ]);

    $token = $this->member->createToken('test')->plainTextToken;

    $response = $this->withHeader('Authorization', "Bearer $token")
                      ->getJson("/api/societies/{$this->society->id}/ledger");

    $response->assertStatus(200)
             ->assertJsonStructure(['ledger', 'summary']);
});