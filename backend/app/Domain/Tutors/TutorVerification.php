<?php

namespace App\Domain\Tutors;

use App\Domain\Notifications\NoticeEvent;
use App\Domain\Notifications\Notifier;
use App\Domain\Tutors\Enums\DocumentKind;
use App\Domain\Tutors\Enums\VerificationLevel;
use App\Domain\Tutors\Enums\VerificationReason;
use App\Domain\Tutors\Enums\VerificationStatus;
use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\TutorProfile;
use App\Models\User;
use App\Models\Verification;
use App\Models\VerificationDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class TutorVerification
{
    /** Private disk: never reachable without a logged link. */
    public const string DISK = 'local';

    private const int MAX_CERTIFICATES = 4;

    private const int REFERENCES = 2;

    public function __construct(private readonly Notifier $notifier) {}

    public function addDocument(TutorProfile $profile, VerificationLevel $level, DocumentKind $kind, UploadedFile $file): Verification
    {
        $path = $file->storeAs(
            "verifications/{$profile->id}",
            Str::random(40).'.'.$file->extension(),
            self::DISK,
        ) ?: throw new ApiException('upload_failed', 500);

        try {
            [$verification, $replaced] = DB::transaction(function () use ($profile, $level, $kind, $file, $path): array {
                $verification = $profile->verifications()->firstOrCreate(
                    ['level' => $level->value],
                    ['status' => VerificationStatus::Draft],
                );
                $verification = $this->lockOpen($verification);
                $same = $verification->documents()->where('kind', $kind)->get();

                if ($kind === DocumentKind::Certificate) {
                    throw_if($same->count() >= self::MAX_CERTIFICATES, new ApiException('too_many_files'));
                    $same = $same->take(0);
                }

                VerificationDocument::whereKey($same->modelKeys())->delete();
                $verification->documents()->create([
                    'kind' => $kind,
                    'path' => $path,
                    'original_name' => Str::limit($file->getClientOriginalName(), 150, ''),
                    'mime' => (string) $file->getMimeType(),
                    'size' => (int) $file->getSize(),
                ]);

                return [$verification, $same->pluck('path')->all()];
            });
        } catch (\Throwable $exception) {
            Storage::disk(self::DISK)->delete($path);
            throw $exception;
        }

        Storage::disk(self::DISK)->delete($replaced);

        return $verification;
    }

    public function removeDocument(TutorProfile $profile, int $documentId): void
    {
        $path = DB::transaction(function () use ($profile, $documentId): string {
            $document = VerificationDocument::query()
                ->whereHas('verification', fn ($query) => $query->where('tutor_profile_id', $profile->id))
                ->findOrFail($documentId);
            $this->lockOpen($document->verification);
            $document->delete();

            return $document->path;
        });

        Storage::disk(self::DISK)->delete($path);
    }

    public function submit(TutorProfile $profile, VerificationLevel $level): Verification
    {
        return DB::transaction(function () use ($profile, $level): Verification {
            $verification = $this->lockOpen($profile->verifications()->where('level', $level->value)->firstOrFail());
            $present = $verification->documents()->pluck('kind')->all();
            $missing = array_filter($level->kinds(), fn (DocumentKind $kind): bool => ! in_array($kind, $present, true));

            if ($present === [] || ($level->needsAll() && $missing !== [])) {
                throw new ApiException('documents_incomplete');
            }

            if ($level === VerificationLevel::Identity) {
                if ($profile->teach_mode === null) {
                    throw new ApiException('profile_incomplete');
                }
                if ($profile->teachesInHomes() && $profile->references()->count() < self::REFERENCES) {
                    throw new ApiException('references_needed');
                }
                if ($profile->is_school_teacher && $profile->declaration_signed_at === null) {
                    throw new ApiException('declaration_needed');
                }
            }

            $verification->update(['status' => VerificationStatus::Submitted, 'submitted_at' => now()]);
            AuditLog::record('verification.submitted', $verification, ['level' => $level->value]);

            return $verification;
        });
    }

    /** @param list<string> $checks */
    public function decide(
        User $staff,
        User $tutor,
        VerificationLevel $level,
        VerificationStatus $decision,
        array $checks,
        ?VerificationReason $reason,
        ?string $note,
    ): Verification {
        return DB::transaction(function () use ($staff, $tutor, $level, $decision, $checks, $reason, $note): Verification {
            $verification = $tutor->tutorProfile?->verifications()->where('level', $level->value)->lockForUpdate()->first();

            if ($verification?->status !== VerificationStatus::Submitted) {
                throw new ApiException('already_decided', 409);
            }

            $approved = $decision === VerificationStatus::Approved;

            if ($approved) {
                $this->ensureChecked($tutor->tutorProfile, $level, $checks);
            }

            $verification->update([
                'status' => $decision,
                'reviewer_id' => $staff->id,
                'reviewed_at' => now(),
                'reason' => $approved ? null : $reason,
                'note' => $note,
                'checks' => $checks,
            ]);
            $this->refreshLevel($tutor->tutorProfile);

            AuditLog::record("verification.{$decision->value}", $verification, [
                'level' => $level->value,
                'tutor' => $tutor->id,
                'checks' => $checks,
                ...($approved ? [] : ['reason' => $reason?->value]),
            ]);
            $this->notifier->send($tutor, NoticeEvent::from("verification_{$decision->value}"), ['level' => $level->value]);

            return $verification;
        });
    }

    /** @param list<string> $checks */
    private function ensureChecked(TutorProfile $profile, VerificationLevel $level, array $checks): void
    {
        if (array_diff($level->checks(), $checks) !== []) {
            throw new ApiException('checks_incomplete');
        }

        if ($level === VerificationLevel::Identity
            && $profile->teachesInHomes()
            && $profile->references()->whereNotNull('called_at')->count() < self::REFERENCES) {
            throw new ApiException('references_not_called');
        }
    }

    /**
     * The level is the last one reached without a gap: 2 and 4 without 3 is level 2.
     * Trusted comes on top of a checked ID and is earned with placements.
     *
     * @param  bool|null  $trusted  Null keeps what it was.
     */
    public function refreshLevel(TutorProfile $profile, ?bool $trusted = null): void
    {
        $approved = $profile->verifications()->where('status', VerificationStatus::Approved)->pluck('level');
        $level = 1;

        while ($approved->contains($level + 1)) {
            $level++;
        }

        $trusted ??= $profile->level === TutorProfile::TRUSTED;
        $profile->update(['level' => $trusted && $level >= TutorSearch::MIN_LEVEL ? TutorProfile::TRUSTED : $level]);
    }

    private function lockOpen(Verification $verification): Verification
    {
        $locked = Verification::query()->lockForUpdate()->findOrFail($verification->id);

        if (! $locked->status->isOpen()) {
            throw new ApiException('verification_closed', 409);
        }

        return $locked;
    }
}
