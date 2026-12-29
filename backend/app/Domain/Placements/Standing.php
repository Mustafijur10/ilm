<?php

namespace App\Domain\Placements;

use App\Domain\Placements\Enums\FeeStatus;
use App\Domain\Settings\Settings;
use App\Domain\Tutors\TutorVerification;
use App\Models\AuditLog;
use App\Models\Placement;
use App\Models\Review;
use App\Models\TutorProfile;

/** What placements do to a tutor's profile: the rating, the pause and the trusted badge. */
final readonly class Standing
{
    /** Below this average nobody becomes trusted. */
    private const float LEAST_RATING = 4.0;

    public function __construct(private Settings $settings, private TutorVerification $verification) {}

    /** Call it inside the transaction that changed a placement or a review. */
    public function refresh(TutorProfile $tutor): void
    {
        $tutor = TutorProfile::lockForUpdate()->findOrFail($tutor->id);
        $reviews = Review::shown()->where('tutor_profile_id', $tutor->id);
        $paused = Placement::where('tutor_profile_id', $tutor->id)->where('fee_status', FeeStatus::Due)->whereNotNull('paused_at')->exists();
        $tutor->update([
            'rating' => $reviews->clone()->avg('rating'),
            'review_count' => $reviews->clone()->count(),
            'fees_paused_at' => $paused ? $tutor->fees_paused_at ?? now() : null,
        ]);

        $before = $tutor->level;
        $this->verification->refreshLevel($tutor, $this->isTrusted($tutor));

        if ($tutor->level !== $before) {
            AuditLog::record('tutor.level_changed', $tutor, ['from' => $before, 'to' => $tutor->level]);
        }
    }

    /** @return array{done: int, needed: int} Fees paid on time since the last late one. */
    public function progress(TutorProfile $tutor): array
    {
        $paid = Placement::where('tutor_profile_id', $tutor->id)->where('fee_status', FeeStatus::Paid);
        $late = $paid->clone()->where('paid_on_time', false)->max('settled_on');

        return [
            'done' => $paid->clone()->where('paid_on_time', true)->when($late, fn ($query, string $day) => $query->where('settled_on', '>', $day))->count(),
            'needed' => $this->settings->get('fees.trusted_payments'),
        ];
    }

    private function isTrusted(TutorProfile $tutor): bool
    {
        ['done' => $done, 'needed' => $needed] = $this->progress($tutor);

        return $done >= $needed && $tutor->fees_paused_at === null
            && ($tutor->rating === null || (float) $tutor->rating >= self::LEAST_RATING);
    }
}
