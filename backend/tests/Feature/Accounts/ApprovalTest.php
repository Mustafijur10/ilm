<?php

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\Role;
use App\Models\AccountReview;
use App\Models\Area;
use App\Models\AuditLog;
use App\Models\User;

beforeEach(function (): void {
    $this->sms = fakeSms();
});

function waiting(array $attributes = [], Role $role = Role::Guardian): User
{
    return User::factory()->pending()->withRole($role)->create($attributes);
}

it('is open only to staff who may approve users', function (Role $role, int $status): void {
    $this->actingAs(person($role))->getJson('/api/v1/admin/approvals')->assertStatus($status);
})->with([
    [Role::SuperAdmin, 200], [Role::Operations, 200], [Role::AreaCoordinator, 200],
    [Role::Finance, 403], [Role::ContentEditor, 403],
    [Role::Guardian, 403], [Role::Tutor, 403], [Role::Student, 403], [Role::Family, 403], [Role::Consultant, 403],
]);

it('lists waiting accounts, oldest first, by role', function (): void {
    $new = waiting(['created_at' => now()]);
    $old = waiting(['created_at' => now()->subDay(), 'status' => AccountStatus::InfoRequested], Role::Tutor);
    person(Role::Guardian);
    $this->actingAs(person(Role::Operations));

    $list = $this->getJson('/api/v1/admin/approvals')->assertOk()->assertJsonPath('stats.waiting', 2);
    expect($list->json('data.*.id'))->toBe([$old->id, $new->id]);
    $this->getJson('/api/v1/admin/approvals?role=tutor')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/approvals?role=finance')->assertUnprocessable();
});

it('approves an account, tells the person and records who did it', function (): void {
    $user = waiting(['created_at' => now()->subMinutes(30)]);
    $admin = person(Role::Operations);

    $this->actingAs($admin)->postJson("/api/v1/admin/approvals/{$user->id}/decision", ['decision' => 'approved'])->assertOk();

    expect($user->fresh()->status)->toBe(AccountStatus::Active)
        ->and($this->sms->messages[0]['to'])->toBe($user->phone)
        ->and($this->sms->messages[0]['message'])->toContain('approved');
    $log = AuditLog::firstWhere('action', 'account.approved');
    expect($log->actor_id)->toBe($admin->id)->and($log->subject_id)->toBe($user->id);

    $this->getJson('/api/v1/admin/approvals')
        ->assertJsonPath('stats.waiting', 0)
        ->assertJsonPath('stats.approved_today', 1)
        ->assertJsonPath('stats.average_minutes', 30);
    $this->postJson("/api/v1/admin/approvals/{$user->id}/decision", ['decision' => 'approved'])
        ->assertConflict()->assertJsonPath('code', 'already_decided');
    expect(AccountReview::count())->toBe(1);
});

it('needs a reason to reject, and shows it to the person', function (): void {
    $user = waiting();
    $address = "/api/v1/admin/approvals/{$user->id}/decision";
    $this->actingAs(person(Role::Operations));

    $this->postJson($address, ['decision' => 'rejected'])->assertJsonValidationErrors('reason');
    $this->postJson($address, ['decision' => 'rejected', 'reason' => 'duplicate', 'note' => 'private note'])->assertOk();

    $me = $this->actingAs($user->fresh())->getJson('/api/v1/auth/me')
        ->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.review_reason', 'duplicate');
    expect($me->content())->not->toContain('private note');
});

it('shows coordinators only their own area', function (): void {
    $own = waiting(['area_id' => areaId('mirpur-10')]);
    $other = waiting(['area_id' => areaId('dhanmondi')]);
    $coordinator = person(Role::AreaCoordinator);
    // Looking after Mirpur includes the sub-areas inside it.
    Area::whereKey(areaId('mirpur'))->update(['coordinator_id' => $coordinator->id]);
    $this->actingAs($coordinator);

    expect($this->getJson('/api/v1/admin/approvals')->json('data.*.id'))->toBe([$own->id]);
    $this->getJson("/api/v1/admin/approvals/{$other->id}")->assertNotFound();
    $this->postJson("/api/v1/admin/approvals/{$other->id}/decision", ['decision' => 'approved'])->assertNotFound();
    expect($other->fresh()->status)->toBe(AccountStatus::PendingReview);
});

it('never lets staff accounts be reviewed here', function (): void {
    $staff = person(Role::Finance);

    $this->actingAs(person(Role::SuperAdmin))->getJson("/api/v1/admin/approvals/{$staff->id}")->assertNotFound();
});

it('points out accounts worth a closer look', function (): void {
    person(Role::Tutor, ['registration_ip' => '10.1.1.1', 'status' => AccountStatus::Suspended]);
    $user = waiting(['registration_ip' => '10.1.1.1']);
    $clean = waiting(['registration_ip' => null]);
    $this->actingAs(person(Role::SuperAdmin));

    $this->getJson("/api/v1/admin/approvals/{$user->id}")
        ->assertJsonPath('checks.same_connection', 1)->assertJsonPath('checks.blocked_connection', true);
    $this->getJson("/api/v1/admin/approvals/{$clean->id}")->assertJsonPath('checks.same_connection', 0);
});
