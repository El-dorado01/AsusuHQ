<?php

use App\Models\User;
use App\Models\Society;
use App\Models\SocietySettings;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->token = $this->user->createToken('test')->plainTextToken;
});

it('creates a society', function () {
    $response = $this->actingAs($this->user)
                      ->postJson('/api/societies', [
                          'name' => 'Test Society',
                          'description' => 'Test desc',
                      ]);

    $response->assertStatus(201)
             ->assertJsonStructure(['society']);

    $this->assertDatabaseHas('societies', ['name' => 'Test Society']);
});

it('shows recommended societies', function () {
    Society::factory()->count(5)->create(['is_public' => true, 'verified' => true]);

    $response = $this->getJson('/api/societies/recommended');

    $response->assertStatus(200)
             ->assertJsonCount(5);
});

it('blocks unverified society actions', function () {
    $society = Society::factory()->create(['verified' => false, 'founder_id' => $this->user->id]);
    SocietySettings::factory()->create(['society_id' => $society->id]);

    $response = $this->withHeader('Authorization', "Bearer {$this->token}")
                      ->postJson("/api/societies/{$society->id}/contributions", [
                          'amount' => 50000,
                          'date' => now()->format('Y-m-d'),
                      ]);

    $response->assertStatus(403);
});