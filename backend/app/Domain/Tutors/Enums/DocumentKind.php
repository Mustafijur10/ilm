<?php

namespace App\Domain\Tutors\Enums;

enum DocumentKind: string
{
    case NidFront = 'nid_front';
    case NidBack = 'nid_back';
    case Selfie = 'selfie';
    case StudentId = 'student_id';
    case Certificate = 'certificate';
    case TeachingVideo = 'teaching_video';

    /** @return list<string> File types, checked by content and not by name. */
    public function mimes(): array
    {
        return match ($this) {
            self::TeachingVideo => ['mp4', 'webm', 'mov'],
            self::Selfie => ['jpg', 'jpeg', 'png', 'webp'],
            default => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
        };
    }

    public function maxKilobytes(): int
    {
        return config($this === self::TeachingVideo ? 'ilm.documents.video_kb' : 'ilm.documents.image_kb');
    }
}
