<?php

namespace App\Domain\Classes;

use App\Domain\Settings\Settings;
use App\Exceptions\ApiException;
use App\Integrations\Video\VideoFiles;
use App\Integrations\Video\VideoRooms;
use App\Models\ClassAttendance;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\Recording;
use App\Models\RoomMessage;
use Illuminate\Support\Facades\DB;

/**
 * A lesson while it runs. Browsers report in every few seconds: that keeps chat and hands
 * up to date, and counts attendance without trusting the video service.
 */
final readonly class LiveRoom
{
    private const int EARLY_MINUTES = 15;

    private const int EXTRA_MINUTES = 30;

    /** A student who stays this long was there. */
    private const int PRESENT_SECONDS = 300;

    private const int LATE_MINUTES = 10;

    /** Without a sign for this long, somebody has left. */
    private const int GONE_SECONDS = 75;

    public function __construct(private VideoRooms $rooms, private Settings $settings) {}

    public static function name(ClassSession $session): string
    {
        return "class-{$session->id}";
    }

    public static function isOpen(ClassSession $session): bool
    {
        return $session->cancelled_at === null && $session->ended_at === null
            && now()->between($session->starts_at->subMinutes(self::EARLY_MINUTES), $session->endsAt()->addMinutes(self::EXTRA_MINUTES));
    }

    /**
     * @param  Enrolment|null  $student  Null is the teacher, who starts the lesson by coming in.
     * @return array<string, mixed>
     */
    public function enter(ClassSession $session, ?Enrolment $student, string $name): array
    {
        $this->mustBeOpen($session);

        if ($student === null) {
            ClassSession::whereKey($session->id)->whereNull('started_at')->update(['started_at' => now()]);
            $session->refresh();
        }

        $started = $session->started_at !== null;

        if ($started && $student !== null) {
            $seat = $session->attendance()->firstOrCreate(['enrolment_id' => $student->id], ['is_present' => false]);
            $seat->update(['joined_at' => $seat->joined_at ?? now(), 'last_seen_at' => now()]);
        }

        $minutes = (int) ceil(now()->diffInMinutes($session->endsAt()->addMinutes(self::EXTRA_MINUTES)));

        return [
            'started' => $started,
            'ticket' => $started ? $this->rooms->ticket(self::name($session), $student === null ? 'teacher' : "student-{$student->id}", $name, $student === null, max(1, $minutes)) : null,
            'can_record' => $student === null && $session->classroom->is_recorded && $this->rooms->canRecord(),
        ];
    }

    /**
     * The state of the room, and a sign of life.
     *
     * @return array<string, mixed>
     */
    public function look(ClassSession $session, ?Enrolment $student, int $after): array
    {
        if ($student !== null && $session->started_at !== null && self::isOpen($session)) {
            // Long gaps do not count: the student was away.
            $gap = 'timestampdiff(second, last_seen_at, ?)';
            DB::table('class_attendance')->where('class_session_id', $session->id)->where('enrolment_id', $student->id)->update([
                'seconds' => DB::raw('seconds + if('.str_replace('?', DB::escape(now()->toDateTimeString()), "last_seen_at is null or {$gap} > ".self::GONE_SECONDS.", 0, {$gap}").')'),
                'last_seen_at' => now(),
            ]);
            DB::table('class_attendance')->where('class_session_id', $session->id)->where('enrolment_id', $student->id)
                ->where('seconds', '>=', self::PRESENT_SECONDS)->update(['is_present' => true]);
        }

        $rows = $session->attendance()->get()->keyBy('enrolment_id');
        $late = max($session->starts_at, $session->started_at ?? $session->starts_at)->addMinutes(self::LATE_MINUTES);

        return [
            'state' => match (true) {
                self::isOpen($session) => $session->started_at === null ? 'waiting' : 'live',
                $session->ended_at === null && $session->cancelled_at === null && $session->starts_at->isFuture() => 'early',
                default => 'over',
            },
            'started_at' => $session->started_at,
            'recording' => Recording::where('class_session_id', $session->id)->where('status', 'running')->exists(),
            'people' => $session->classroom->enrolments()->inside()->orderBy('student_name')->get()->map(function (Enrolment $enrolment) use ($rows, $late): array {
                $row = $rows[$enrolment->id] ?? null;

                return [
                    'id' => $enrolment->id,
                    'name' => $enrolment->student_name,
                    'here' => $row?->last_seen_at !== null && $row->last_seen_at->gt(now()->subSeconds(self::GONE_SECONDS)),
                    'came' => $row?->joined_at !== null,
                    'late' => $row?->joined_at !== null && $row->joined_at->gt($late),
                    'hand' => $row?->hand_raised_at !== null,
                ];
            }),
            'messages' => RoomMessage::with('enrolment')->where('class_session_id', $session->id)->where('id', '>', $after)
                ->latest('id')->limit(100)->get()->reverse()->values()->map($this->message(...)),
        ];
    }

    /** @return array<string, mixed> */
    public function say(ClassSession $session, ?Enrolment $student, string $text): array
    {
        $this->mustBeOpen($session);

        return $this->message(RoomMessage::create(['class_session_id' => $session->id, 'enrolment_id' => $student?->id, 'body' => $text])->load('enrolment'));
    }

    public function hand(ClassSession $session, Enrolment $student, bool $up): void
    {
        $this->mustBeOpen($session);
        ClassAttendance::where('class_session_id', $session->id)->where('enrolment_id', $student->id)->update(['hand_raised_at' => $up ? now() : null]);
    }

    public function mute(ClassSession $session, Enrolment $student, string $track): void
    {
        $this->rooms->mute(self::name($session), "student-{$student->id}", $track);
    }

    public function record(ClassSession $session, bool $on): void
    {
        $this->mustBeOpen($session);
        $running = Recording::where('class_session_id', $session->id)->where('status', 'running')->get();

        if (! $on) {
            $running->each(fn (Recording $recording) => $this->rooms->stopRecording($recording->external_id));

            return;
        }

        if ($running->isNotEmpty()) {
            return;
        }

        if (! $session->classroom->is_recorded || $session->started_at === null || ! $this->rooms->canRecord()) {
            throw new ApiException('cannot_record', 409);
        }

        $path = "classes/{$session->classroom_id}/{$session->id}-".now()->timestamp.'.mp4';
        Recording::create([
            'class_session_id' => $session->id, 'external_id' => $this->rooms->record(self::name($session), $path), 'status' => 'running', 'path' => $path,
        ]);
    }

    public function end(ClassSession $session): void
    {
        DB::transaction(function () use ($session): void {
            $changed = ClassSession::whereKey($session->id)->whereNotNull('started_at')->whereNull('ended_at')->whereNull('cancelled_at')
                ->update(['ended_at' => now()]);

            if ($changed === 0) {
                throw new ApiException('lesson_changed', 409);
            }

            // Everybody who did not come is marked absent. The teacher can still correct it.
            $absent = $session->classroom->enrolments()->inside()->pluck('id')->diff($session->attendance()->pluck('enrolment_id'));
            $session->attendance()->createMany($absent->map(fn (int $id): array => ['enrolment_id' => $id, 'is_present' => false]));
            $session->attendance()->update(['hand_raised_at' => null]);
        });

        // The lesson is over for ILM even when the video service does not answer.
        Recording::where('class_session_id', $session->id)->where('status', 'running')->get()
            ->each(fn (Recording $recording) => rescue(fn () => $this->rooms->stopRecording($recording->external_id)));
        rescue(fn () => $this->rooms->close(self::name($session)));
    }

    /** Lessons whose teacher forgot to end them. */
    public function endForgotten(): void
    {
        ClassSession::whereNotNull('started_at')->whereNull('ended_at')->whereNull('cancelled_at')
            ->whereRaw('date_add(starts_at, interval minutes + ? minute) < ?', [self::EXTRA_MINUTES, now()])
            ->eachById(fn (ClassSession $session) => rescue(fn () => $this->end($session)));
    }

    /**
     * What the video service tells about a finished recording.
     *
     * @param  array<string, mixed>  $facts
     */
    public function recorded(array $facts): void
    {
        $file = $facts['fileResults'][0] ?? null;
        $ready = ($facts['status'] ?? null) === 'EGRESS_COMPLETE' && $file !== null;
        Recording::where('external_id', $facts['egressId'] ?? '')->where('status', 'running')->update([
            'status' => $ready ? 'ready' : 'failed',
            'seconds' => $ready ? intdiv((int) ($file['duration'] ?? 0), 1_000_000_000) : null,
            'size' => $ready ? (int) ($file['size'] ?? 0) : null,
        ]);
    }

    /** Recordings are kept for a limited time. */
    public function deleteOld(VideoFiles $files): void
    {
        Recording::watchable()->where('created_at', '<', now()->subDays($this->settings->get('classes.recording_days')))
            ->eachById(fn (Recording $recording) => rescue(function () use ($files, $recording): void {
                $files->delete($recording->path);
                $recording->update(['deleted_at' => now()]);
            }));
    }

    private function mustBeOpen(ClassSession $session): void
    {
        if (! self::isOpen($session)) {
            throw new ApiException('room_closed', 409);
        }
    }

    /** @return array<string, mixed> */
    private function message(RoomMessage $message): array
    {
        return [
            ...$message->only(['id', 'body', 'created_at']),
            'person' => $message->enrolment_id,
            'name' => $message->enrolment?->student_name,
        ];
    }
}
