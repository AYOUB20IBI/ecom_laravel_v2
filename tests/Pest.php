<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/** @param  list<string>  $permissions */
function staff(array $permissions = []): User
{
    return User::factory()->withPermissions($permissions)->create();
}

function owner(): User
{
    return User::factory()->owner()->create();
}
