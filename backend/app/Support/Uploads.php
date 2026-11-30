<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Where uploaded pictures (logos, covers, KHQR, menu photos, plan payment screenshots) are stored.
 * The disk comes from UPLOADS_DISK:
 *   - "public" (default, local dev): storage/app/public, needs `php artisan storage:link`.
 *   - "s3": an S3 (or S3-compatible) bucket from the AWS_* settings.
 *   - Laravel Cloud: the attached bucket's disk name (the server's own disk is wiped on every deploy).
 * The bucket must allow public reads (bucket policy). We never send a "public-read" ACL,
 * because new AWS buckets refuse ACLs.
 *
 * Every read and write of an uploaded file must go through this class.
 */
class Uploads
{
    public static function disk(): string
    {
        return config('filesystems.uploads');
    }

    /** True when pictures live on this server (so `storage:link` is needed). */
    public static function isLocal(): bool
    {
        return config('filesystems.disks.'.self::disk().'.driver') === 'local';
    }

    public static function url(?string $path): ?string
    {
        return $path ? Storage::disk(self::disk())->url($path) : null;
    }

    /**
     * Store an uploaded file in a folder and return its path.
     * The disks do not throw, so a failed write returns false: turn that into a plain
     * message on the form field instead of saving "false" as the picture.
     */
    public static function store(UploadedFile $file, string $directory, string $field = 'file'): string
    {
        try {
            $path = $file->store($directory, self::disk());
        } catch (Throwable $e) {
            report($e);
            $path = false;
        }

        if (! is_string($path) || $path === '') {
            Log::error('Upload failed', ['disk' => self::disk(), 'directory' => $directory]);

            throw ValidationException::withMessages([
                $field => 'We could not save this picture. Please try again in a moment.',
            ]);
        }

        return $path;
    }

    /** Delete a stored file now. Never fails the request: a missing or locked file is only logged. */
    public static function delete(?string $path): void
    {
        if (! $path) {
            return;
        }

        try {
            Storage::disk(self::disk())->delete($path);
        } catch (Throwable $e) {
            Log::warning('Could not delete an old upload', ['path' => $path, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Delete a replaced file after the response, and only if the request succeeded,
     * so a failed save never leaves a row pointing at a deleted picture.
     */
    public static function deleteLater(?string $path): void
    {
        if ($path) {
            defer(fn () => self::delete($path));
        }
    }
}
