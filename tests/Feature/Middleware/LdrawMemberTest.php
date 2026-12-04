<?php

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('sends guests to log in and forbids users who are not LDraw.org members', function () {
    $route = route('poll.index');

    $this->get($route)->assertRedirectToRoute('login');

    $user = User::factory()->create();
    $this->actingAs($user)->get($route)->assertForbidden();

    $user->syncPermissions([Permission::LdrawMemberAccess, Permission::PollVote]);
    $this->actingAs($user)->get($route)->assertOk();
});
