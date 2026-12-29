<?php

use App\Domain\Accounts\Enums\Role;
use App\Domain\Classes\Enums\EnrolmentStatus;
use App\Domain\Classes\LiveRoom;
use App\Integrations\Video\LiveKitRooms;
use App\Integrations\Video\VideoFiles;
use App\Integrations\Video\VideoRooms;
use App\Models\Classroom;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\Recording;
use App\Models\RoomMessage;
use App\Models\User;
use Illuminate\Support\Facades\Http;

/** @return array{ClassSession, User} A lesson that starts now, and its teacher. */
function lesson(array $changes = []): array
{
    $classroom = Classroom::factory()->create(['is_recorded' => true]);
    $session = $classroom->sessions()->create(['starts_at' => now()->startOfMinute(), 'minutes' => 60, 'is_planned' => false, ...$changes]);

    return [$session, $classroom->tutorProfile->user];
}

function learner(ClassSession $session, string $name = 'Rafi Hasan', array $changes = []): Enrolment
{
    return Enrolment::create([
        'classroom_id' => $session->classroom_id, 'user_id' => person(Role::Student)->id, 'student_name' => $name,
        'status' => EnrolmentStatus::Active, 'joined_at' => now()->subWeek(), 'paid_until' => Enrolment::today()->addWeeks(3), ...$changes,
    ]);
}

function useLiveKit(): void
{
    config([
        'services.livekit' => ['url' => 'wss://video.test', 'key' => 'lk-key', 'secret' => 'lk-secret'],
        'services.recordings' => ['url' => 'https://files.test', 'key' => 'fk', 'secret' => 'fs', 'bucket' => 'lessons', 'region' => 'auto'],
    ]);
    app()->bind(VideoRooms::class, LiveKitRooms::class);
}

test('students wait for the teacher, then attendance counts by itself', function (): void {
    [$session, $teacher] = lesson();
    $rafi = learner($session);
    $mim = learner($session, 'Mim Akter');
    $room = "/api/v1/class-sessions/{$session->id}";

    $this->actingAs($rafi->user)->postJson("{$room}/enter")->assertOk()->assertJsonPath('data.started', false)->assertJsonPath('data.ticket', null);
    $this->getJson($room)->assertJsonPath('data.state', 'waiting')->assertJsonPath('data.me', $rafi->id);
    $this->actingAs($teacher)->postJson("{$room}/enter")->assertJsonPath('data.started', true);

    $this->actingAs($rafi->user)->postJson("{$room}/enter")->assertJsonPath('data.started', true);

    foreach (range(1, 11) as $ignored) {
        $this->travel(30)->seconds();
        $this->postJson("{$room}/look", ['after' => 0])->assertOk()->assertJsonPath('data.state', 'live');
    }

    // Ten minutes away do not count.
    $this->travel(10)->minutes();
    $this->postJson("{$room}/look", ['after' => 0]);
    expect($session->attendance()->firstWhere('enrolment_id', $rafi->id))->seconds->toBe(330)->is_present->toBeTrue();

    $this->actingAs($teacher)->postJson("{$room}/look", ['after' => 0])
        ->assertJsonPath('data.people.1.name', 'Rafi Hasan')->assertJsonPath('data.people.1.here', true)->assertJsonPath('data.people.0.came', false);
    $this->postJson("{$room}/end")->assertNoContent();
    $this->postJson("{$room}/end")->assertStatus(409);
    expect($session->attendance()->firstWhere('enrolment_id', $mim->id)->is_present)->toBeFalse()->and($session->refresh()->state())->toBe('done');
    $this->actingAs($rafi->user)->postJson("{$room}/enter")->assertStatus(409)->assertJsonPath('code', 'room_closed');
    $this->postJson("{$room}/look", ['after' => 0])->assertJsonPath('data.state', 'over');
});

test('a full class of 30 is counted correctly', function (): void {
    [$session, $teacher] = lesson();
    $students = collect(range(1, 30))->map(fn (int $number) => learner($session, sprintf('Student %02d', $number)));
    $room = "/api/v1/class-sessions/{$session->id}";
    $this->actingAs($teacher)->postJson("{$room}/enter")->assertOk();

    // Three do not come, and three leave after a minute.
    $came = $students->take(27);
    $came->each(fn (Enrolment $seat) => $this->actingAs($seat->user)->postJson("{$room}/enter")->assertOk());

    foreach (range(1, 6) as $minute) {
        $this->travel(60)->seconds();
        $came->take($minute === 1 ? 27 : 24)->each(fn (Enrolment $seat) => $this->actingAs($seat->user)->postJson("{$room}/look", ['after' => 0])->assertOk());
    }

    $this->actingAs($teacher)->postJson("{$room}/end")->assertNoContent();
    expect($session->attendance()->where('is_present', true)->count())->toBe(24)->and($session->attendance()->count())->toBe(30);
});

test('chat, hands and who may come in', function (): void {
    [$session, $teacher] = lesson();
    $rafi = learner($session);
    $room = "/api/v1/class-sessions/{$session->id}";
    $this->actingAs($teacher)->postJson("{$room}/enter");
    $this->postJson("{$room}/messages", ['body' => 'Write down the formula.'])->assertCreated()->assertJsonPath('data.person', null);

    $this->actingAs($rafi->user)->postJson("{$room}/enter");
    $this->postJson("{$room}/messages", ['body' => 'Call me on 01712345678'])->assertStatus(422);
    $first = RoomMessage::sole();
    $this->postJson("{$room}/messages", ['body' => 'Is it the angle?'])->assertCreated();
    $this->postJson("{$room}/hand", ['up' => true])->assertNoContent();
    $this->postJson("{$room}/look", ['after' => $first->id])->assertJsonCount(1, 'data.messages')
        ->assertJsonPath('data.messages.0.name', 'Rafi Hasan')->assertJsonPath('data.people.0.hand', true);
    $this->postJson("{$room}/end")->assertForbidden();
    $this->actingAs($teacher)->postJson("{$room}/hand", ['up' => false, 'student' => $rafi->id])->assertNoContent();
    expect($session->attendance()->sole()->hand_raised_at)->toBeNull();

    $this->actingAs(person(Role::Student))->getJson($room)->assertNotFound();
    $left = learner($session, 'Old Student', ['status' => EnrolmentStatus::Ended]);
    $this->actingAs($left->user)->postJson("{$room}/enter")->assertNotFound();
    $trial = learner($session, 'Trial Student', ['status' => EnrolmentStatus::Trial, 'paid_until' => null, 'trial_ends_at' => now()->addHour()]);
    $this->actingAs($trial->user)->postJson("{$room}/enter")->assertOk();
});

test('the room opens shortly before the lesson, and forgotten lessons end by themselves', function (): void {
    [$session, $teacher] = lesson(['starts_at' => now()->addHour()->startOfMinute()]);
    $room = "/api/v1/class-sessions/{$session->id}";
    $this->actingAs($teacher)->postJson("{$room}/enter")->assertStatus(409);
    $this->getJson($room)->assertJsonPath('data.state', 'early');

    $this->travel(50)->minutes();
    $this->postJson("{$room}/enter")->assertOk();
    $this->travel(2)->hours();
    app(LiveRoom::class)->endForgotten();
    expect($session->refresh()->ended_at)->not->toBeNull();
});

test('the video service gets signed tickets and only the teacher can record', function (): void {
    useLiveKit();
    Http::preventStrayRequests();
    Http::fake([
        'https://video.test/twirp/livekit.Egress/StartRoomCompositeEgress' => Http::response(['egress_id' => 'EG_1']),
        'https://video.test/*' => Http::response([]),
        'https://files.test/*' => Http::response('', 204),
    ]);
    [$session, $teacher] = lesson();
    $rafi = learner($session);
    $room = "/api/v1/class-sessions/{$session->id}";

    $ticket = $this->actingAs($teacher)->postJson("{$room}/enter")->assertJsonPath('data.can_record', true)->json('data.ticket');
    [$head, $body, $signature] = explode('.', $ticket['token']);
    $claims = json_decode(base64_decode(strtr($body, '-_', '+/')), true);
    expect($ticket['url'])->toBe('wss://video.test')
        ->and($signature)->toBe(rtrim(strtr(base64_encode(hash_hmac('sha256', "{$head}.{$body}", 'lk-secret', true)), '+/', '-_'), '='))
        ->and($claims)->iss->toBe('lk-key')->sub->toBe('teacher')->video->room->toBe("class-{$session->id}");

    $this->postJson("{$room}/record", ['on' => true])->assertNoContent();
    $this->postJson("{$room}/record", ['on' => true])->assertNoContent();
    $recording = Recording::sole();
    $this->postJson("{$room}/mute", ['student' => $rafi->id, 'track' => 'TR_1'])->assertNoContent();
    Http::assertSent(fn ($request) => str_ends_with($request->url(), 'MutePublishedTrack') && $request['identity'] === "student-{$rafi->id}");

    $student = $this->actingAs($rafi->user)->postJson("{$room}/enter")->assertJsonPath('data.can_record', false)->json('data.ticket.token');
    expect(json_decode(base64_decode(strtr(explode('.', $student)[1], '-_', '+/')), true)['video']['canPublishSources'])->toBe(['camera', 'microphone']);
    $this->postJson("{$room}/record", ['on' => true])->assertForbidden();
    $this->actingAs($teacher)->postJson("{$room}/end")->assertNoContent();
    Http::assertSent(fn ($request) => str_ends_with($request->url(), 'StopEgress') && $request['egress_id'] === 'EG_1');

    // Only a message signed with our secret counts.
    $message = json_encode(['event' => 'egress_ended', 'egressInfo' => [
        'egressId' => 'EG_1', 'status' => 'EGRESS_COMPLETE', 'fileResults' => [['duration' => '3600000000000', 'size' => '5000']],
    ]]);
    $send = fn (string $text, string $token) => $this->call('POST', '/api/v1/video/webhook', server: ['HTTP_AUTHORIZATION' => $token, 'CONTENT_TYPE' => 'application/webhook+json'], content: $text);
    $token = LiveKitRooms::token(['sha256' => base64_encode(hash('sha256', $message, true))], 60);
    $send($message, 'wrong')->assertUnauthorized();
    $send("{$message} ", $token)->assertUnauthorized();
    $send($message, $token)->assertNoContent();
    expect($recording->refresh())->status->toBe('ready')->seconds->toBe(3600);

    $link = $this->actingAs($rafi->user)->get("/api/v1/class-recordings/{$recording->id}")->assertRedirect()->headers->get('Location');
    expect($link)->toStartWith("https://files.test/lessons/classes/{$session->classroom_id}/")->toContain('X-Amz-Signature=');
    $this->actingAs(person(Role::Student))->get("/api/v1/class-recordings/{$recording->id}")->assertNotFound();

    $this->travel(91)->days();
    app(LiveRoom::class)->deleteOld(app(VideoFiles::class));
    expect($recording->refresh()->deleted_at)->not->toBeNull();
    Http::assertSent(fn ($request) => $request->method() === 'DELETE');
});

test('links to recordings follow the published S3 example', function (): void {
    config(['services.recordings' => [
        'url' => 'https://s3.amazonaws.com', 'key' => 'AKIAIOSFODNN7EXAMPLE', 'secret' => 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY',
        'bucket' => 'examplebucket', 'region' => 'us-east-1',
    ]]);
    $this->travelTo('2013-05-24 00:00:00 UTC');
    $link = app(VideoFiles::class)->link('test.txt', 1440);
    // Signed again by hand from the published steps, with the bucket in the path.
    $query = 'X-Amz-Algorithm=AWS4-HMAC-SHA256&X-Amz-Credential=AKIAIOSFODNN7EXAMPLE%2F20130524%2Fus-east-1%2Fs3%2Faws4_request&X-Amz-Date=20130524T000000Z&X-Amz-Expires=86400&X-Amz-SignedHeaders=host';
    $text = "AWS4-HMAC-SHA256\n20130524T000000Z\n20130524/us-east-1/s3/aws4_request\n".hash('sha256', "GET\n/examplebucket/test.txt\n{$query}\nhost:s3.amazonaws.com\n\nhost\nUNSIGNED-PAYLOAD");
    $sign = fn (string $data, string $key): string => hash_hmac('sha256', $data, $key, true);
    $key = $sign('aws4_request', $sign('s3', $sign('us-east-1', $sign('20130524', 'AWS4wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY'))));
    expect($link)->toBe("https://s3.amazonaws.com/examplebucket/test.txt?{$query}&X-Amz-Signature=".hash_hmac('sha256', $text, $key));
});
