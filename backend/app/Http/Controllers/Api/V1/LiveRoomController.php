<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Accounts\Enums\Permission;
use App\Domain\Accounts\Support\WithoutContact;
use App\Domain\Classes\LiveRoom;
use App\Http\Controllers\Controller;
use App\Integrations\Video\LiveKitRooms;
use App\Integrations\Video\VideoFiles;
use App\Integrations\Video\VideoRooms;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\Recording;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The room of one lesson, for its teacher and its students. */
class LiveRoomController extends Controller
{
    public function __construct(private readonly LiveRoom $room) {}

    public function show(Request $request, ClassSession $session): JsonResponse
    {
        $student = $this->whoIs($request, $session);
        $classroom = $session->classroom;

        return response()->json(['data' => [
            ...$session->only(['id', 'starts_at', 'minutes', 'topic', 'classroom_id']),
            'title' => $classroom->title,
            'teacher' => $classroom->tutorProfile->user->name,
            'me' => $student?->id,
            'my_name' => $student->student_name ?? $request->user()->name,
            'video' => app(VideoRooms::class) instanceof LiveKitRooms,
            ...$this->room->look($session, $student, 0),
        ]]);
    }

    public function enter(Request $request, ClassSession $session): JsonResponse
    {
        $student = $this->whoIs($request, $session);

        return response()->json(['data' => $this->room->enter($session, $student, $student->student_name ?? $request->user()->name)]);
    }

    public function look(Request $request, ClassSession $session): JsonResponse
    {
        $after = $request->validate(['after' => ['required', 'integer', 'min:0']])['after'];

        return response()->json(['data' => $this->room->look($session, $this->whoIs($request, $session), (int) $after)]);
    }

    public function say(Request $request, ClassSession $session): JsonResponse
    {
        $student = $this->whoIs($request, $session);
        $text = $request->validate(['body' => ['required', 'string', 'max:500', new WithoutContact]])['body'];

        return response()->json(['data' => $this->room->say($session, $student, $text)], 201);
    }

    /** Students raise their own hand; the teacher takes a hand down. */
    public function hand(Request $request, ClassSession $session): Response
    {
        $student = $this->whoIs($request, $session);
        $data = $request->validate(['up' => ['required', 'boolean'], 'student' => ['nullable', 'integer']]);
        $student ??= $session->classroom->enrolments()->findOrFail($data['student'] ?? 0);
        $this->room->hand($session, $student, $data['up']);

        return response()->noContent();
    }

    public function mute(Request $request, ClassSession $session): Response
    {
        $this->onlyTeacher($request, $session);
        $data = $request->validate(['student' => ['required', 'integer'], 'track' => ['required', 'string', 'max:60']]);
        $this->room->mute($session, $session->classroom->enrolments()->findOrFail($data['student']), $data['track']);

        return response()->noContent();
    }

    public function record(Request $request, ClassSession $session): Response
    {
        $this->onlyTeacher($request, $session);
        $this->room->record($session, $request->validate(['on' => ['required', 'boolean']])['on']);

        return response()->noContent();
    }

    public function end(Request $request, ClassSession $session): Response
    {
        $this->onlyTeacher($request, $session);
        $this->room->end($session);

        return response()->noContent();
    }

    public function watch(Request $request, Recording $recording, VideoFiles $files): RedirectResponse
    {
        abort_unless($recording->status === 'ready' && $recording->deleted_at === null, 404);

        if (! $request->user()->can(Permission::ManageClasses->value)) {
            $this->whoIs($request, $recording->session);
        }

        return redirect()->away($files->link($recording->path));
    }

    public function webhook(Request $request): Response
    {
        abort_unless(LiveKitRooms::isGenuine($request), 401);
        $event = json_decode($request->getContent(), true);

        if (($event['event'] ?? null) === 'egress_ended') {
            $this->room->recorded($event['egressInfo'] ?? []);
        }

        return response()->noContent();
    }

    /** The student, or null for the teacher of this lesson. Everybody else gets a 404. */
    private function whoIs(Request $request, ClassSession $session): ?Enrolment
    {
        $user = $request->user();

        if ($session->classroom->tutorProfile->user_id === $user->id) {
            return null;
        }

        $seats = $session->classroom->enrolments()->inside()->where('user_id', $user->id)
            ->when($request->integer('enrolment'), fn ($query, int $id) => $query->whereKey($id));

        // A trial covers the lessons before its end only.
        return $seats->where(fn ($query) => $query->where('status', '!=', 'trial')->orWhere('trial_ends_at', '>', $session->starts_at))->firstOrFail();
    }

    private function onlyTeacher(Request $request, ClassSession $session): void
    {
        abort_unless($session->classroom->tutorProfile->user_id === $request->user()->id, 403);
    }
}
