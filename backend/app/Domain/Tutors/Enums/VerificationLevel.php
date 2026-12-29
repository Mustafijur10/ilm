<?php

namespace App\Domain\Tutors\Enums;

/** Level 1 is the confirmed phone. Level 5 is earned through placements (step 10). */
enum VerificationLevel: int
{
    case Identity = 2;
    case Education = 3;
    case Skill = 4;

    /** @return list<DocumentKind> */
    public function kinds(): array
    {
        return match ($this) {
            self::Identity => [DocumentKind::NidFront, DocumentKind::NidBack, DocumentKind::Selfie],
            self::Education => [DocumentKind::StudentId, DocumentKind::Certificate],
            self::Skill => [DocumentKind::TeachingVideo],
        };
    }

    /** Identity needs every file; the others need at least one. */
    public function needsAll(): bool
    {
        return $this === self::Identity;
    }

    /** @return list<string> What staff confirm before approving. */
    public function checks(): array
    {
        return match ($this) {
            self::Identity => ['name_matches', 'selfie_matches', 'video_call'],
            self::Education => ['documents_genuine'],
            self::Skill => ['sample_reviewed'],
        };
    }
}
