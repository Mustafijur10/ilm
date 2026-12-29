<?php

namespace App\Domain\Academy;

use App\Domain\Accounts\Enums\Role;
use App\Domain\Notifications\NoticeEvent;
use App\Domain\Notifications\Notifier;
use App\Domain\Settings\Settings;
use App\Exceptions\ApiException;
use App\Models\AcademyTrial;
use App\Models\AuditLog;
use App\Models\TutorProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class Trials
{
    public function __construct(private Notifier $notifier, private Settings $settings) {}

    /** @param array<string, mixed> $data */
    public function request(array $data, ?User $user): AcademyTrial
    {
        $same = AcademyTrial::where('phone', $data['phone'])->where('academy_course_id', $data['academy_course_id'])
            ->whereIn('status', ['new', 'scheduled'])->exists();

        if ($same) {
            throw new ApiException('trial_requested', 409);
        }

        return AcademyTrial::create([
            ...$data, 'status' => 'new', 'locale' => app()->getLocale(),
            'user_id' => $user?->role() === Role::Family ? $user->id : null,
        ]);
    }

    /** Also used to move it to another time or teacher. */
    public function schedule(AcademyTrial $trial, TutorProfile $tutor, CarbonImmutable $starts, string $link): void
    {
        DB::transaction(function () use ($trial, $tutor, $starts, $link): void {
            $trial = AcademyTrial::with(['course', 'user'])->lockForUpdate()->findOrFail($trial->id);

            if (! in_array($trial->status, ['new', 'scheduled', 'missed'], true)) {
                throw new ApiException('trial_changed', 409);
            }

            $trial->update([
                'status' => 'scheduled', 'tutor_profile_id' => $tutor->id, 'starts_at' => $starts, 'meeting_link' => $link,
                'minutes' => $this->settings->get('academy.trial_minutes'),
            ]);
            AuditLog::record('academy.trial_scheduled', $trial);
            $course = $trial->course->getAttribute("title_{$trial->locale}");
            $facts = ['course' => $course, 'starts_at' => $starts->toIso8601String(), 'timezone' => $trial->timezone, 'link' => $link];
            $trial->user === null
                ? $this->notifier->toPhone($trial->phone, $trial->locale, NoticeEvent::TrialScheduled, $facts)
                : $this->notifier->send($trial->user, NoticeEvent::TrialScheduled, $facts);
            $this->notifier->send($tutor->user, NoticeEvent::TrialAssigned, [...$facts, 'timezone' => 'Asia/Dhaka']);
        });
    }

    public function finish(AcademyTrial $trial, string $status, ?string $note): void
    {
        $changed = AcademyTrial::whereKey($trial->id)->whereIn('status', ['new', 'scheduled', 'done', 'missed'])
            ->update(['status' => $status, 'staff_note' => $note]);

        if ($changed === 0) {
            throw new ApiException('trial_changed', 409);
        }

        AuditLog::record("academy.trial_{$status}", $trial);
    }
}
