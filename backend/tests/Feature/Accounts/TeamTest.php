<?php

use App\Domain\Accounts\Enums\Role;
use App\Models\Area;
use App\Models\User;

beforeEach(function (): void {
    $this->sms = fakeSms();
    $this->admin = person(Role::SuperAdmin);
    $this->actingAs($this->admin);
});

it('adds a team member who can log in with the temporary password and a code', function (): void {
    $password = $this->postJson('/api/v1/admin/team', ['name' => 'Rifat Hasan', 'phone' => '01812345678', 'role' => 'operations'])
        ->assertCreated()->json('data.temporary_password');
    expect($this->sms->messages)->toBeEmpty();

    auth()->forgetGuards();
    $this->postJson('/api/v1/auth/login', ['login' => '01812345678', 'password' => $password])->assertJsonPath('data.next', 'verify');
    $this->postJson('/api/v1/auth/otp/verify', ['code' => $this->sms->lastCode()])
        ->assertJsonPath('data.user.role', 'operations')->assertJsonPath('data.user.must_change_password', true);
});

it('changes a role, stops access and never touches your own account', function (): void {
    $member = person(Role::AreaCoordinator);
    Area::whereKey(areaId('uttara'))->update(['coordinator_id' => $member->id]);

    $this->patchJson("/api/v1/admin/team/{$member->id}", ['role' => 'finance', 'active' => false])->assertNoContent();
    expect(User::find($member->id)->role())->toBe(Role::Finance)
        ->and(Area::where('coordinator_id', $member->id)->exists())->toBeFalse();
    $this->actingAs(User::find($member->id))->getJson('/api/v1/admin/pricing')->assertForbidden();

    $this->actingAs($this->admin)->patchJson("/api/v1/admin/team/{$this->admin->id}", ['active' => false])
        ->assertConflict()->assertJsonPath('code', 'not_yourself');
});

it('refuses customer roles, used numbers and customer accounts', function (): void {
    $tutor = person(Role::Tutor, ['phone' => '+8801712345421']);

    $this->postJson('/api/v1/admin/team', ['name' => 'A B', 'phone' => '01812345678', 'role' => 'guardian'])->assertJsonValidationErrors('role');
    $this->postJson('/api/v1/admin/team', ['name' => 'A B', 'phone' => '01712345421', 'role' => 'finance'])->assertJsonValidationErrors('phone');
    $this->patchJson("/api/v1/admin/team/{$tutor->id}", ['role' => 'finance'])->assertNotFound();
    $this->postJson("/api/v1/admin/team/{$tutor->id}/password")->assertNotFound();
});
