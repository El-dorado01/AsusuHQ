<?php

use App\Models\User;
use App\Models\Society;
use App\Models\SocietyRequest;

/**
 * @property User $exec
 * @property Society $society
 */

beforeEach(function () {
    $this->exec = User::factory()->create();
    $this->society = Society::factory()->create([
        'founder_id' => $this->exec->id,
        'verified' => true,
    ]);
    $this->society->members()->attach($this->exec->id, ['role' => 'executive', 'status' => 'active']);
});

it('approves payout request', function () {
    $member = User::factory()->create();
    $this->society->members()->attach($member->id, ['role' => 'member', 'status' => 'active']);

    $request = SocietyRequest::create([
        'society_id' => $this->society->id,
        'user_id' => $member->id,
        'type' => 'payout',
        'details' => json_encode(['amount' => 500000]),
    ]);

    $token = $this->exec->createToken('test')->plainTextToken;

    $response = $this->withHeader('Authorization', "Bearer $token")
                      ->postJson("/api/admin/societies/{$this->society->id}/requests/approve", [
                          'request_id' => $request->id,
                          'action' => 'approve',
                      ]);

    $response->assertStatus(200);
    $this->assertDatabaseHas('society_ledgers', [
        'type' => 'payout',
        'user_id' => $member->id,
    ]);
});