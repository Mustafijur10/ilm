<?php

use App\Domain\Accounts\Enums\Role;
use App\Domain\Settings\Settings;
use App\Models\Area;
use App\Models\Category;
use App\Models\TutorProfile;
use Database\Seeders\CatalogSeeder;

it('lists areas as a tree in the chosen language', function (): void {
    $this->getJson('/api/v1/areas')->assertOk()
        ->assertJsonPath('data.0.name', 'Dhaka')->assertJsonPath('data.0.children.0.children.0.name', 'Mirpur 1');
    $this->withHeader('Accept-Language', 'bn')->getJson('/api/v1/areas')->assertJsonPath('data.0.name', 'ঢাকা');
});

it('offers only skills whose category is switched on', function (): void {
    $names = fn (): array => $this->getJson('/api/v1/subjects')->json('data.categories.*.name');
    expect($names())->toContain('Languages')->not->toContain('Sports & fitness');

    $languages = Category::firstWhere('slug', 'languages');
    $this->actingAs(person(Role::Operations))
        ->patchJson("/api/v1/admin/categories/{$languages->id}", ['status' => 'off'])->assertNoContent();
    expect($names())->not->toContain('Languages');
});

it('adds a category, subcategory and skill without a developer', function (): void {
    $this->actingAs(person(Role::Operations));
    $parent = null;
    foreach (['Gardening', 'Home garden', 'Vegetables'] as $name) {
        $parent = $this->postJson('/api/v1/admin/categories', [
            'parent_id' => $parent, 'name_en' => $name, 'name_bn' => 'বাগান', 'status' => 'live', 'mode' => 'home',
        ])->assertCreated()->json('data.id');
    }

    expect($this->getJson('/api/v1/subjects')->json('data.categories.*.skills.*.name'))->toContain('Vegetables');
    // Nothing goes inside a skill.
    $this->postJson('/api/v1/admin/categories', ['parent_id' => $parent, 'name_en' => 'Too deep', 'name_bn' => 'বেশি'])
        ->assertUnprocessable();
});

it('opens an area only when it has enough verified tutors and enough women', function (): void {
    app(Settings::class)->update('areas', ['min_tutors' => 2, 'min_female_percent' => 50]);
    $mirpur = Area::firstWhere('slug', 'mirpur');
    $tutor = function (string $gender, int $level): void {
        TutorProfile::for(person(Role::Tutor, ['gender' => $gender]))->fill(['level' => $level])->save();
        TutorProfile::latest('id')->first()->areas()->sync([areaId('mirpur-10'), areaId('mirpur-11')]);
    };
    $open = fn () => $this->patchJson("/api/v1/admin/areas/{$mirpur->id}", ['is_live' => true]);
    $this->actingAs(person(Role::Operations));

    $tutor('male', 2);
    $tutor('female', 1);
    $open()->assertConflict()->assertJsonPath('code', 'area_gate_closed');

    $tutor('male', 2);
    $open()->assertConflict();

    $tutor('female', 3);
    $tutor('female', 2);
    $row = collect($this->getJson('/api/v1/admin/areas')->json('data'))->firstWhere('id', $mirpur->id);
    expect($row)->toMatchArray(['tutors' => 4, 'female_percent' => 50, 'passes' => true]);
    $open()->assertNoContent();
    expect($mirpur->fresh()->is_live)->toBeTrue();
    $this->patchJson("/api/v1/admin/areas/{$mirpur->id}", ['is_live' => false])->assertNoContent();
});

it('accepts only coordinators as coordinators', function (): void {
    $this->actingAs(person(Role::Operations));
    $area = areaId('uttara');

    $this->patchJson("/api/v1/admin/areas/{$area}", ['coordinator_id' => person(Role::Finance)->id])->assertJsonValidationErrors('coordinator_id');
    $this->patchJson("/api/v1/admin/areas/{$area}", ['coordinator_id' => person(Role::AreaCoordinator)->id])->assertNoContent();
    $this->patchJson("/api/v1/admin/areas/{$area}", ['coordinator_id' => null])->assertNoContent();
});

it('is closed to staff without the permission', function (Role $role): void {
    $this->actingAs(person($role))->getJson('/api/v1/admin/areas')->assertForbidden();
    $this->postJson('/api/v1/admin/categories', [])->assertForbidden();
})->with([Role::AreaCoordinator, Role::Finance, Role::ContentEditor, Role::Tutor]);

it('keeps admin changes when starting data is loaded again', function (): void {
    Area::firstWhere('slug', 'uttara')->update(['name_en' => 'Uttara Model Town']);
    $count = Area::count() + Category::count();

    $this->seed(CatalogSeeder::class);

    expect(Area::count() + Category::count())->toBe($count)
        ->and(Area::firstWhere('slug', 'uttara')->name_en)->toBe('Uttara Model Town');
});
