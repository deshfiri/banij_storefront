<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Photos sent with a review: checked (a real JPEG, PNG or WebP picture, at most
 * MAX_BYTES), then drawn again as a JPEG no wider or taller than MAX_SIDE. The
 * redraw drops anything hidden in the file — camera details, GPS position — and
 * keeps pages light. Saved under public/uploads/reviews, served as plain files.
 */
final class ReviewPhotos
{
    public const MAX_PHOTOS = 5;

    public const MAX_BYTES = 5 * 1024 * 1024;

    private const MAX_SIDE = 1600;

    /** About 100 MB to draw in memory: any phone photo, not a decompression bomb. */
    private const MAX_PIXELS = 25_000_000;

    private const DIR = 'uploads/reviews';

    /** Why a photo cannot be taken ('photos.too_many', 'photos.too_big', 'photos.not_image'), or null. */
    public static function problem(UploadedFile $file): ?string
    {
        if (! $file->isValid()) {
            return $file->getError() === UPLOAD_ERR_INI_SIZE || $file->getError() === UPLOAD_ERR_FORM_SIZE ? 'too_big' : 'not_image';
        }

        if ($file->getSize() > self::MAX_BYTES) {
            return 'too_big';
        }

        $info = @getimagesize($file->getRealPath());

        return $info !== false && in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) && $info[0] * $info[1] <= self::MAX_PIXELS
            ? null
            : 'not_image';
    }

    /** Store a checked photo; its path under public/, or null when it could not be read. */
    public static function store(UploadedFile $file): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));

        if ($source === false) {
            return null;
        }

        $source = self::upright($source, $file);
        $w = imagesx($source);
        $h = imagesy($source);
        $scale = min(1, self::MAX_SIDE / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $out = imagecreatetruecolor($nw, $nh);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255)); // a transparent PNG on white
        imagecopyresampled($out, $source, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($source);

        $relative = self::DIR.'/'.gmdate('Y/m').'/'.Str::random(32).'.jpg';
        $absolute = public_path($relative);

        if (! is_dir(dirname($absolute))) {
            @mkdir(dirname($absolute), 0755, true);
        }

        $saved = imagejpeg($out, $absolute, 82);
        imagedestroy($out);

        return $saved ? $relative : null;
    }

    /** Remove stored photos (when a review is not kept). */
    public static function delete(array $paths): void
    {
        foreach ($paths as $path) {
            if (is_string($path) && str_starts_with($path, self::DIR.'/') && ! str_contains($path, '..')) {
                @unlink(public_path($path));
            }
        }
    }

    /** A phone photo stands the right way up (its EXIF orientation), before that is dropped. */
    private static function upright(\GdImage $image, UploadedFile $file): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($file->getRealPath());
        $angle = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        return $rotated === false ? $image : $rotated;
    }
}
