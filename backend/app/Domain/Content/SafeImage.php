<?php

namespace App\Domain\Content;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Turns an upload into a new JPEG. That makes it small, removes the place and
 * time hidden in photos, and keeps out files that only pretend to be pictures.
 */
final class SafeImage
{
    public const array RULES = ['file', 'mimes:jpg,jpeg,png,webp', 'max:5120'];

    /** A picture that unpacks to more than this could use up the memory. */
    private const int MAX_PIXELS = 24_000_000;

    private const string PUBLIC_FOLDER = 'photos';

    /** Fills the whole size and cuts off what sticks out. Returns the name for the public address. */
    public static function publish(UploadedFile $file, string $field, int $width, int $height, int $leastSide = 200): string
    {
        $source = self::open($file, $field, $leastSide);
        $scale = max($width / imagesx($source), $height / imagesy($source));
        [$cutWidth, $cutHeight] = [(int) ($width / $scale), (int) ($height / $scale)];
        $jpeg = self::draw($source, $width, $height, $cutWidth, $cutHeight);
        $name = Str::lower(Str::random(40)).'.jpg';
        Storage::disk('public')->put(self::PUBLIC_FOLDER."/{$name}", $jpeg);

        return $name;
    }

    public static function unpublish(?string $name): void
    {
        if ($name !== null) {
            Storage::disk('public')->delete(self::PUBLIC_FOLDER."/{$name}");
        }
    }

    /** Keeps the whole picture and never makes it larger. Returns the private path. */
    public static function keepPrivate(UploadedFile $file, string $field, string $folder, int $longestSide = 2000): string
    {
        $source = self::open($file, $field, 50);
        [$width, $height] = [imagesx($source), imagesy($source)];
        $scale = min(1, $longestSide / max($width, $height));
        $jpeg = self::draw($source, max(1, (int) ($width * $scale)), max(1, (int) ($height * $scale)), $width, $height);
        $path = $folder.'/'.Str::lower(Str::random(40)).'.jpg';
        Storage::disk('local')->put($path, $jpeg);

        return $path;
    }

    public static function url(?string $name): ?string
    {
        return $name === null ? null : '/api/v1/'.self::PUBLIC_FOLDER."/{$name}";
    }

    private static function open(UploadedFile $file, string $field, int $leastSide): GdImage
    {
        [$width, $height] = @getimagesize($file->getPathname()) ?: [0, 0];
        $problem = fn (): ValidationException => ValidationException::withMessages([
            $field => trans('validation.photo_size', ['size' => $leastSide]),
        ]);

        if (min($width, $height) < $leastSide || $width * $height > self::MAX_PIXELS) {
            throw $problem();
        }

        return @imagecreatefromstring($file->getContent()) ?: throw $problem();
    }

    private static function draw(GdImage $source, int $width, int $height, int $cutWidth, int $cutHeight): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
        imagecopyresampled(
            $image, $source, 0, 0,
            intdiv(imagesx($source) - $cutWidth, 2), intdiv(imagesy($source) - $cutHeight, 2),
            $width, $height, $cutWidth, $cutHeight,
        );
        ob_start();
        imagejpeg($image, null, 85);

        return (string) ob_get_clean();
    }
}
