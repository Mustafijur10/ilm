<?php

namespace App\Domain\Classes;

use App\Domain\Content\SafeImage;
use App\Domain\Tutors\TutorVerification;
use App\Exceptions\ApiException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Notes, homework and videos. They are private: only the classroom can open them. */
final class ClassFile
{
    /** @return list<mixed> */
    public static function rules(): array
    {
        return ['file', 'mimes:pdf,jpg,jpeg,png,webp,mp4', 'max:'.config('ilm.documents.video_kb')];
    }

    /** @return array{path: string, mime: string, size: int} */
    public static function keep(UploadedFile $file, string $field, int $classroomId): array
    {
        $folder = "classes/{$classroomId}";
        $mime = (string) $file->getMimeType();

        if (str_starts_with($mime, 'image/')) {
            $path = SafeImage::keepPrivate($file, $field, $folder);

            return ['path' => $path, 'mime' => 'image/jpeg', 'size' => Storage::disk(TutorVerification::DISK)->size($path)];
        }

        $path = $file->storeAs($folder, Str::lower(Str::random(40)).'.'.$file->extension(), TutorVerification::DISK)
            ?: throw new ApiException('upload_failed', 500);

        return ['path' => $path, 'mime' => $mime, 'size' => (int) $file->getSize()];
    }

    public static function drop(?string $path): void
    {
        if ($path !== null) {
            Storage::disk(TutorVerification::DISK)->delete($path);
        }
    }

    /** Players can jump inside a video, which needs a real file. */
    public static function show(?string $path, ?string $mime): BinaryFileResponse
    {
        $disk = Storage::disk(TutorVerification::DISK);
        abort_unless($path !== null && $disk->exists($path), 404);

        return response()->file($disk->path($path), [
            'Content-Type' => $mime ?? 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
