<?php

use App\Domain\Accounts\Enums\Role;
use App\Models\AuditLog;
use App\Models\Package;

function quote(int $taka, bool $trusted = false): array
{
    return test()->getJson('/api/v1/pricing/quote?salary_minor='.($taka * 100).'&trusted='.(int) $trusted)
        ->assertOk()->json('data');
}

it('calculates the placement fee', function (int $salary, bool $trusted, int $rate, int $fee): void {
    expect(quote($salary, $trusted))->toMatchArray([
        'rate_percent' => $rate, 'fee_minor' => $fee * 100, 'keep_minor' => ($salary - $fee) * 100,
    ]);
})->with([
    [5000, false, 30, 1500], [5100, false, 25, 1275], [6000, false, 25, 1500], [10000, false, 25, 2500],
    [15000, false, 20, 3000], [25000, false, 20, 4000], [6000, true, 20, 1200], [25000, true, 15, 3750],
]);

it('uses a changed fee at once, without a code change', function (): void {
    expect(quote(6000)['fee_minor'])->toBe(150000);

    $this->actingAs(person(Role::Finance))->putJson('/api/v1/admin/fee-slabs', ['slabs' => [
        ['up_to_minor' => 800000, 'rate_percent' => 10, 'cap_minor' => null],
        ['up_to_minor' => null, 'rate_percent' => 15, 'cap_minor' => 300000],
    ]])->assertNoContent();

    expect(quote(6000)['fee_minor'])->toBe(60000)
        ->and(quote(50000)['fee_minor'])->toBe(300000)
        ->and(AuditLog::where('action', 'fee_slabs.updated')->count())->toBe(1);
});

it('refuses slabs with gaps or a wrong order', function (array $limits): void {
    $slabs = array_map(fn (?int $limit): array => ['up_to_minor' => $limit, 'rate_percent' => 10, 'cap_minor' => null], $limits);

    $this->actingAs(person(Role::SuperAdmin))->putJson('/api/v1/admin/fee-slabs', ['slabs' => $slabs])
        ->assertJsonValidationErrors('slabs');
    expect(quote(6000)['fee_minor'])->toBe(150000);
})->with([[[500, 400, null]], [[500, 500, null]], [[500, 600]], [[null, null]], [[]]]);

it('changes rules and package prices', function (): void {
    $this->actingAs(person(Role::SuperAdmin));
    $fees = $this->getJson('/api/v1/admin/settings/fees')->json('data');

    $this->putJson('/api/v1/admin/settings/fees', [...$fees, 'trusted_discount_points' => 10, 'reminder_days' => [30, 20]])->assertNoContent();
    expect(quote(6000, true)['rate_percent'])->toBe(15);
    $this->getJson('/api/v1/pricing')->assertJsonPath('data.rules.reminder_days', [20, 30]);
    $this->putJson('/api/v1/admin/settings/fees', [...$fees, 'reminder_days' => [60]])->assertJsonValidationErrors('pause_days');

    $basic = Package::firstWhere('slug', 'matching-basic');
    $this->putJson('/api/v1/admin/packages', ['packages' => [['id' => $basic->id, 'price_minor' => 35000, 'is_active' => true]]])->assertNoContent();
    expect($this->getJson('/api/v1/pricing')->json('data.packages.0.price_minor'))->toBe(35000);
});

it('shows new company details to visitors and logs who changed them', function (): void {
    $admin = person(Role::SuperAdmin);
    $company = $this->getJson('/api/v1/site')->json('data.company');

    $this->actingAs($admin)->putJson('/api/v1/admin/settings/company', [...$company, 'hotline' => '09600-000000'])->assertNoContent();

    $this->getJson('/api/v1/site')->assertJsonPath('data.company.hotline', '09600-000000');
    $log = AuditLog::firstWhere('action', 'settings.company');
    expect($log->actor_id)->toBe($admin->id)->and($log->data['to'])->toBe(['hotline' => '09600-000000']);
});

it('protects settings by permission', function (Role $role, int $company, int $fees, int $team): void {
    $this->actingAs(person($role));

    $this->getJson('/api/v1/admin/settings/company')->assertStatus($company);
    $this->getJson('/api/v1/admin/settings/fees')->assertStatus($fees);
    $this->getJson('/api/v1/admin/pricing')->assertStatus($fees);
    $this->getJson('/api/v1/admin/team')->assertStatus($team);
    $this->getJson('/api/v1/admin/settings/unknown')->assertNotFound();
})->with([
    [Role::SuperAdmin, 200, 200, 200], [Role::Finance, 403, 200, 403], [Role::Operations, 403, 403, 403],
    [Role::AreaCoordinator, 403, 403, 403], [Role::Tutor, 403, 403, 403],
]);
