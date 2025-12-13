<?php

use App\Models\User;

beforeEach(function () {
    $this->superAdmin = User::factory()->create(['is_super_admin' => true]);
    $this->token = $this->superAdmin->createToken('test')->plainTextToken;
});

it('allows super admin to view societies', function () {
    $response = $this->withHeader('Authorization', "Bearer {$this->token}")
                      ->getJson('/api/super/societies');

    $response->assertStatus(200);
});

it('blocks regular user from super admin routes', function () {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $response = $this->withHeader('Authorization', "Bearer $token")
                      ->getJson('/api/super/societies');

    $response->assertStatus(403);
});