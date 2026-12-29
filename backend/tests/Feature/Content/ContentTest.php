<?php

use App\Domain\Accounts\Enums\Role;
use App\Models\Banner;
use App\Models\ContactMessage;
use App\Models\ContentItem;
use App\Models\Page;
use Database\Seeders\ContentSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->editor = person(Role::ContentEditor);
    $this->both = fn (string $text): array => ['en' => $text, 'bn' => "{$text} বাংলা"];
});

it('gives visitors the pages in their language', function (): void {
    $this->getJson('/api/v1/pages/privacy')->assertOk()->assertJsonPath('data.title', 'Privacy policy')->assertJsonCount(7, 'data.sections');
    $this->withHeader('Accept-Language', 'bn')->getJson('/api/v1/pages/privacy')->assertJsonPath('data.title', 'গোপনীয়তা নীতি');
    $this->getJson('/api/v1/pages/home')->assertJsonPath('data.sections.0.block', 'carousel');
    $this->getJson('/api/v1/pages/unknown')->assertNotFound();
    expect($this->getJson('/api/v1/pages')->json('data.*.slug'))->toContain('about', 'pricing', 'contact', 'terms', 'refund-policy', 'code-of-conduct');
});

it('keeps what staff wrote when the seeder runs again', function (): void {
    $page = Page::firstWhere('slug', 'terms');
    $page->update(['live' => [...$page->live, 'title' => ['en' => 'Our terms', 'bn' => 'শর্ত']]]);
    ContentItem::where('kind', 'faq')->limit(3)->delete();
    $left = ContentItem::count();
    $this->seed(ContentSeeder::class);
    expect($page->refresh()->live['title']['en'])->toBe('Our terms')->and(ContentItem::count())->toBe($left)->and(Banner::count())->toBe(3);
});

it('shows a draft only to editors until it is published', function (): void {
    $page = Page::firstWhere('slug', 'terms');
    $content = [...$page->live, 'title' => ($this->both)('New terms')];
    $send = fn (bool $publish, array $change = []) => $this->actingAs($this->editor)->putJson("/api/v1/admin/pages/{$page->id}", [
        'content' => [...$content, ...$change], 'in_footer' => false, 'publish' => $publish,
    ]);

    $send(false)->assertNoContent();
    $this->getJson("/api/v1/admin/pages/{$page->id}/preview")->assertJsonPath('data.title', 'New terms');
    $this->getJson("/api/v1/admin/pages/{$page->id}")->assertJsonPath('data.has_draft', true)->assertJsonPath('data.editor', $this->editor->name);
    $this->getJson('/api/v1/pages/terms')->assertJsonPath('data.title', 'Terms of service');

    $send(true)->assertNoContent();
    $this->getJson('/api/v1/pages/terms')->assertJsonPath('data.title', 'New terms');
    $this->assertDatabaseHas('audit_logs', ['action' => 'page.published', 'actor_id' => $this->editor->id]);

    $send(false, ['title' => ($this->both)('Worse terms')])->assertNoContent();
    $this->deleteJson("/api/v1/admin/pages/{$page->id}/draft")->assertNoContent();
    $this->getJson("/api/v1/admin/pages/{$page->id}")->assertJsonPath('data.content.title.en', 'New terms');
});

it('lets the parts of the home page move and hide, but never disappear', function (): void {
    $page = Page::firstWhere('slug', 'home');
    $sections = array_reverse($page->live['sections']);
    $sections[0]['visible'] = false;
    $send = fn (array $sections) => $this->actingAs($this->editor)->putJson("/api/v1/admin/pages/{$page->id}", [
        'content' => [...$page->live, 'sections' => $sections], 'in_footer' => true, 'publish' => true,
    ]);

    $send(array_slice($sections, 1))->assertJsonValidationErrors('content.sections');
    $send([...$sections, $sections[1]])->assertJsonValidationErrors('content.sections');
    $send($sections)->assertNoContent();
    $this->getJson('/api/v1/pages/home')->assertJsonCount(7, 'data.sections')->assertJsonPath('data.sections.0.block', 'academy');
    expect($page->refresh()->in_footer)->toBeFalse();
});

it('creates and deletes own pages, but keeps the ones the website needs', function (): void {
    $this->actingAs($this->editor);
    $this->postJson('/api/v1/admin/pages', ['title' => ($this->both)('X'), 'slug' => 'admin'])->assertJsonValidationErrors('slug');
    $this->postJson('/api/v1/admin/pages', ['title' => ($this->both)('X'), 'slug' => 'terms'])->assertJsonValidationErrors('slug');
    $id = $this->postJson('/api/v1/admin/pages', ['title' => ($this->both)('Careers'), 'slug' => 'careers'])->assertCreated()->json('data.id');
    $this->getJson('/api/v1/pages/careers')->assertNotFound();

    $content = Page::findOrFail($id)->draft;
    $content['sections'][] = ['block' => null, 'visible' => true, 'title' => ($this->both)('Jobs'), 'text' => ($this->both)('Write to us.')];
    $this->putJson("/api/v1/admin/pages/{$id}", ['content' => $content, 'in_footer' => true, 'publish' => true])->assertNoContent();
    $this->getJson('/api/v1/pages/careers')->assertJsonPath('data.sections.0.text', 'Write to us.');
    expect(collect($this->getJson('/api/v1/pages')->json('data'))->firstWhere('slug', 'careers')['in_footer'])->toBeTrue();

    $this->deleteJson("/api/v1/admin/pages/{$id}")->assertNoContent();
    $this->deleteJson('/api/v1/admin/pages/'.Page::firstWhere('slug', 'terms')->id)->assertConflict()->assertJsonPath('code', 'page_needed');
});

it('manages questions, people and milestones', function (): void {
    $this->actingAs($this->editor);
    $question = ['content' => ['question' => ($this->both)('Why?'), 'answer' => ($this->both)('Because.')], 'group' => 'fees', 'image' => null, 'is_visible' => true];
    $id = $this->postJson('/api/v1/admin/content/faq', $question)->assertCreated()->json('data.id');
    $this->postJson('/api/v1/admin/content/faq', [...$question, 'group' => 'nowhere'])->assertJsonValidationErrors('group');
    $this->getJson('/api/v1/content/faq?group=fees')->assertJsonPath('data.4.question', 'Why?');

    $ids = ContentItem::where('kind', 'faq')->orderBy('sort')->pluck('id');
    $this->putJson('/api/v1/admin/content/faq/order', ['ids' => $ids->reverse()->values()])->assertNoContent();
    $this->getJson('/api/v1/content/faq')->assertJsonPath('data.0.question', 'Why?');

    $this->putJson("/api/v1/admin/content/items/{$id}", [...$question, 'is_visible' => false])->assertNoContent();
    expect($this->getJson('/api/v1/content/faq')->json('data.*.id'))->not->toContain($id);
    $this->deleteJson("/api/v1/admin/content/items/{$id}")->assertNoContent();
    // Names in brackets wait for staff.
    expect($this->getJson('/api/v1/content/team')->json('data.*.name'))->toBe(['Tanvir', 'Area coordinators']);
    $this->getJson('/api/v1/content/secrets')->assertNotFound();
});

it('shows banners on their days', function (): void {
    $this->travelTo('2027-03-01 06:00:00');
    $this->actingAs($this->editor);
    $banner = [
        'content' => [...array_fill_keys(['badge', 'highlight', 'text', 'primary_label', 'secondary_label'], ['en' => null, 'bn' => null]), 'title' => ($this->both)('SSC prep')],
        'placement' => 'tutors', 'audience' => 'guardian', 'is_live' => true, 'primary_link' => '/tutors', 'secondary_link' => null, 'primary_style' => 'accent',
        'form' => null, 'overlay' => '#0f4d47', 'image' => null, 'image_mobile' => null, 'starts_on' => '2027-03-05', 'ends_on' => '2027-03-10',
    ];
    $id = $this->postJson('/api/v1/admin/banners', $banner)->assertCreated()->json('data.id');
    $state = fn () => collect($this->getJson('/api/v1/admin/banners')->json('data'))->firstWhere('id', $id)['state'];

    foreach ([['2027-03-04 06:00:00', 'scheduled', 0], ['2027-03-04 19:00:00', 'live', 1], ['2027-03-10 12:00:00', 'live', 1], ['2027-03-11 06:00:00', 'over', 0]] as [$time, $expected, $shown]) {
        $this->travelTo($time);
        expect($state())->toBe($expected);
        $this->getJson('/api/v1/banners')->assertJsonCount($shown, 'data.tutors')->assertJsonCount(3, 'data.home');
    }

    $this->putJson("/api/v1/admin/banners/{$id}", [...$banner, 'primary_link' => 'javascript:alert(1)'])->assertJsonValidationErrors('primary_link');
    $this->putJson("/api/v1/admin/banners/{$id}", [...$banner, 'primary_link' => '//evil.example'])->assertJsonValidationErrors('primary_link');
    $this->putJson('/api/v1/admin/settings/carousel', ['autoplay' => false, 'arrows' => true, 'dots' => true, 'pause_on_hover' => true, 'seconds' => 8])->assertNoContent();
    $this->getJson('/api/v1/banners')->assertJsonPath('data.carousel.seconds', 8)->assertJsonPath('data.carousel.autoplay', false);
    $this->deleteJson("/api/v1/admin/banners/{$id}")->assertNoContent();
});

it('cuts uploaded pictures to size', function (): void {
    Storage::fake('public');
    $this->actingAs($this->editor);
    $name = $this->post('/api/v1/admin/images', ['image' => UploadedFile::fake()->image('wide.png', 900, 900), 'use' => 'share'])->assertCreated()->json('data.name');
    [$width, $height] = getimagesizefromstring(Storage::disk('public')->get("photos/{$name}"));
    expect([$width, $height])->toBe([1200, 630]);
    $this->postJson('/api/v1/admin/images', ['image' => UploadedFile::fake()->create('a.jpg', 5, 'image/jpeg'), 'use' => 'share'])->assertJsonValidationErrors('image');
});

it('keeps everyone else out of the content pages', function (Role $role): void {
    $this->actingAs(person($role));

    foreach (['pages', 'banners', 'content/faq', 'settings/carousel'] as $path) {
        $this->getJson("/api/v1/admin/{$path}")->assertForbidden();
    }
})->with([Role::Guardian, Role::Finance, Role::Operations]);

it('collects contact messages for our team', function (): void {
    $message = ['name' => 'Rafiq Islam', 'phone' => '01712345678', 'role' => 'school', 'topic' => 'partnership', 'message' => 'We would like to work with you.'];
    $this->postJson('/api/v1/contact-messages', [...$message, 'phone' => '12'])->assertJsonValidationErrors('phone');
    $this->postJson('/api/v1/contact-messages', $message)->assertCreated();

    $this->actingAs(person(Role::Finance))->getJson('/api/v1/admin/messages')->assertForbidden();
    $this->actingAs(person(Role::Operations))->getJson('/api/v1/admin/messages')->assertJsonPath('waiting', 1)->assertJsonPath('data.0.phone', '+8801712345678');
    $id = ContactMessage::value('id');
    $this->postJson("/api/v1/admin/messages/{$id}/answer", ['note' => 'Called back'])->assertNoContent();
    $this->getJson('/api/v1/admin/messages?tab=answered')->assertJsonPath('data.0.note', 'Called back')->assertJsonPath('waiting', 0);
});
