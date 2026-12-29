<?php

namespace App\Domain\Safety;

use App\Domain\Accounts\Enums\Permission;
use App\Domain\Matching\Enums\ApplicationStatus;
use App\Domain\Notifications\NoticeEvent;
use App\Domain\Notifications\Notifier;
use App\Domain\Safety\Enums\Outcome;
use App\Domain\Safety\Enums\ReportType;
use App\Domain\Safety\Enums\Severity;
use App\Exceptions\ApiException;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Placement;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Reports from families, tutors and visitors, each answered within a day. */
final readonly class Reports
{
    public const int ANSWER_HOURS = 24;

    public function __construct(private Notifier $notifier, private Suspensions $suspensions) {}

    /**
     * People this person really dealt with: a tuition together, or shared phone numbers.
     *
     * @return Collection<string, array{user: User, placement: Placement|null}> Newest first, by "placement:5" or "application:8".
     */
    public function peopleOf(User $user): Collection
    {
        $mine = fn (Builder $query, string $guardian) => $query->where(fn (Builder $either) => $either
            ->whereRelation($guardian, 'guardian_id', $user->id)
            ->orWhereRelation('tutorProfile', 'user_id', $user->id));
        $other = fn (User $guardian, User $tutor): User => $user->is($guardian) ? $tutor : $guardian;

        $placements = Placement::with(['guardian', 'tutorProfile.user'])
            ->where(fn (Builder $either) => $either->where('guardian_id', $user->id)->orWhereRelation('tutorProfile', 'user_id', $user->id))
            ->latest('id')->limit(50)->get()
            ->mapWithKeys(fn (Placement $placement): array => ["placement:{$placement->id}" => [
                'user' => $other($placement->guardian, $placement->tutorProfile->user), 'placement' => $placement,
            ]]);
        $applications = $mine(Application::with(['requirement.guardian', 'tutorProfile.user']), 'requirement')
            ->where('status', ApplicationStatus::Shortlisted)
            ->latest('id')->limit(50)->get()
            ->mapWithKeys(fn (Application $application): array => ["application:{$application->id}" => [
                'user' => $other($application->requirement->guardian, $application->tutorProfile->user), 'placement' => null,
            ]]);

        return $placements->union($applications)->unique(fn (array $row): int => $row['user']->id);
    }

    /**
     * @param  array{reporter_id: int|null, reporter_name: string, reporter_phone: string, about_user_id: int|null, about_text: string|null, placement_id: int|null, details: string}  $data
     * @param  bool  $known  The two really dealt with each other, so a serious report stops the contact at once.
     * @param  list<string>  $files
     */
    public function open(ReportType $type, array $data, bool $known, array $files): Report
    {
        return DB::transaction(function () use ($type, $data, $known, $files): Report {
            $severity = $type->severity();
            $report = Report::create([
                ...$data, 'type' => $type, 'severity' => $severity, 'due_at' => now()->addHours(self::ANSWER_HOURS),
            ]);
            $report->files()->createMany(array_map(fn (string $path): array => ['path' => $path], $files));
            $report->events()->create(['kind' => 'received']);

            if ($known && $severity === Severity::High) {
                $this->pause($report);
            }

            $staff = User::permission(Permission::HandleReports->value)->where('status', 'active')->get();

            foreach ($staff as $person) {
                $this->notifier->send($person, NoticeEvent::ReportOpened, ['report' => $report->reference(), 'id' => $report->id], sms: $severity === Severity::High);
            }

            return $report;
        });
    }

    public function addNote(Report $report, string $kind, ?string $note): void
    {
        $report->events()->create(['staff_id' => auth()->id(), 'kind' => $kind, 'note' => $note]);
    }

    public function changeSeverity(Report $report, Severity $severity): void
    {
        DB::transaction(function () use ($report, $severity): void {
            $report = $this->lockOpen($report);
            $report->update(['severity' => $severity]);
            $this->addNote($report, 'severity', $severity->value);
        });
    }

    /** Stops or allows the contact of the person while we look into it. */
    public function setPause(Report $report, bool $paused): void
    {
        DB::transaction(function () use ($report, $paused): void {
            $report = $this->lockOpen($report);
            $paused ? $this->pause($report) : $this->unpause($report);
        });
    }

    public function suspend(Report $report, string $reason): void
    {
        DB::transaction(function () use ($report, $reason): void {
            $report = $this->lockOpen($report);
            $this->suspensions->start($report->about ?? throw new ApiException('nobody_to_suspend', 409), $reason, $report);
            $this->addNote($report, 'suspended', $reason);
        });
    }

    public function resolve(Report $report, Outcome $outcome, string $answer): void
    {
        DB::transaction(function () use ($report, $outcome, $answer): void {
            $report = $this->lockOpen($report);
            $report->update(['resolved_at' => now(), 'resolved_by' => auth()->id(), 'outcome' => $outcome, 'answer' => $answer]);
            $this->addNote($report, 'resolved', $answer);
            $this->unpause($report);
            AuditLog::record('report.resolved', $report, ['outcome' => $outcome->value]);

            if ($report->reporter !== null) {
                $this->notifier->send($report->reporter, NoticeEvent::ReportResolved, ['report' => $report->reference()]);
            }
        });
    }

    private function pause(Report $report): void
    {
        if ($report->about === null || $report->about->isStaff()) {
            return;
        }

        $report->update(['paused_contact' => true]);
        $report->about->update(['contact_paused_at' => $report->about->contact_paused_at ?? now()]);
        $this->addNote($report, 'paused', null);
    }

    private function unpause(Report $report): void
    {
        if (! $report->paused_contact) {
            return;
        }

        $report->update(['paused_contact' => false]);
        $this->addNote($report, 'unpaused', null);

        // Another serious report about the same person may still be open.
        if (! Report::where('about_user_id', $report->about_user_id)->whereNull('resolved_at')->where('paused_contact', true)->exists()) {
            $report->about?->update(['contact_paused_at' => null]);
        }
    }

    private function lockOpen(Report $report): Report
    {
        $locked = Report::with(['about', 'reporter'])->lockForUpdate()->findOrFail($report->id);

        if ($locked->resolved_at !== null) {
            throw new ApiException('already_decided', 409);
        }

        return $locked;
    }
}
