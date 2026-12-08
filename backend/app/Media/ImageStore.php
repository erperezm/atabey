<?php

namespace App\Media;

use GdImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Keeps small pictures (product photos, the project logo) in the private storage of the core.
 *
 * Hosting without SSH cannot make a `storage` symlink, so files are never served from a public
 * folder: the API reads them back from here and answers with cache headers (ATB-3.5). Every
 * upload is decoded and re-encoded with GD, which also drops anything that is not really an
 * image, and is scaled down so its longest side is at most `$maxSide` pixels.
 */
class ImageStore
{
    /** The longest side, in pixels, a stored picture may have. */
    public const MAX_SIDE = 400;

    private const JPEG_QUALITY = 85;

    private function disk(): Filesystem
    {
        return Storage::disk('local');
    }

    /**
     * Resizes and stores the upload in `$directory` under a new random name.
     *
     * @return string The path to keep (relative to the disk)
     */
    public function store(UploadedFile $file, string $directory, int $maxSide = self::MAX_SIDE): string
    {
        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));

        if (! $source instanceof GdImage) {
            throw new RuntimeException('The file is not a readable image.');
        }

        $image = $this->scaled($source, $maxSide);

        ob_start();
        imagejpeg($image, null, self::JPEG_QUALITY);
        $bytes = (string) ob_get_clean();

        $path = trim($directory, '/').'/'.Str::lower((string) Str::ulid()).'.jpg';
        $this->disk()->put($path, $bytes);

        return $path;
    }

    /** The bytes of a stored picture, or null when it is gone. */
    public function read(string $path): ?string
    {
        return $this->disk()->exists($path) ? $this->disk()->get($path) : null;
    }

    public function delete(?string $path): void
    {
        if ($path !== null && $path !== '') {
            $this->disk()->delete($path);
        }
    }

    /** The same picture, no larger than `$maxSide` on its longest side and never enlarged. */
    private function scaled(GdImage $source, int $maxSide): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $ratio = min(1, $maxSide / max($width, $height));
        $newWidth = max(1, (int) round($width * $ratio));
        $newHeight = max(1, (int) round($height * $ratio));

        $target = imagecreatetruecolor($newWidth, $newHeight);

        // JPEG has no transparency: paint it on white so transparent PNGs do not turn black.
        imagefill($target, 0, 0, (int) imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $target;
    }
}
