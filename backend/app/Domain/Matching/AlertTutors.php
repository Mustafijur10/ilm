<?php

namespace App\Domain\Matching;

use App\Domain\Notifications\NoticeEvent;
use App\Domain\Notifications\Notifier;
use App\Models\Requirement;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/** Tells the best fitting tutors about a new job. Others find it on the job board. */
final class AlertTutors implements ShouldQueue
{
    use Queueable;

    private const int MOST = 30;

    private const int LOWEST_MATCH = 50;

    public function __construct(private readonly int $requirementId) {}

    public function handle(Matcher $matcher, Notifier $notifier, Requirements $requirements): void
    {
        $requirement = Requirement::query()->openForTutors()->find($this->requirementId);

        if ($requirement === null) {
            return;
        }

        // All or nobody, so a second try cannot send the same SMS twice.
        DB::transaction(fn () => $matcher->candidates($requirement, self::MOST)
            ->where('percent', '>=', self::LOWEST_MATCH)
            ->each(fn (array $row) => $notifier->send($row['tutor']->user, NoticeEvent::NewJob, $requirements->facts($requirement))));
    }
}
