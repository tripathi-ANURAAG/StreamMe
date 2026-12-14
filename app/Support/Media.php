<?php

namespace App\Support;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class Media
{
    public const IMAGE = ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=8192,max_height=8192'];

    /** Persist the new paths atomically and remove replaced uploads only after commit. */
    public static function replace(array $files, Closure $save): void
    {
        $paths = [];
        try {
            foreach ($files as $key => $file) {
                if ($file instanceof UploadedFile) {
                    $paths[$key] = $key === 'thumbnail'
                        ? $file->store('thumbnails', 'public')
                        : $file->store('images', 'local');
                    if (! $paths[$key]) {
                        throw new \RuntimeException('Image storage is unavailable.');
                    }
                }
            }
            $old = DB::transaction(fn () => $save($paths));
        } catch (Throwable $error) {
            self::removeUploads($paths);
            throw $error;
        }

        self::removeUploads(array_intersect_key($old, $paths));
    }

    private static function removeUploads(array $paths): void
    {
        foreach ($paths as $path) {
            if ($path && str_starts_with($path, 'images/')) {
                Storage::disk('local')->delete($path);
            } elseif ($path && str_starts_with($path, 'thumbnails/')) {
                Storage::disk('public')->delete($path);
            }
        }
    }

    public static function available(?string $path): bool
    {
        return filled($path) && (! config('media.ephemeral') || is_file(self::file($path)));
    }

    private static function file(string $path): string
    {
        return match (true) {
            str_starts_with($path, 'videos/'), str_starts_with($path, 'thumbnails/') => Storage::disk('public')->path($path),
            default => Storage::disk('local')->path($path),
        };
    }

    public static function response(?string $path): BinaryFileResponse
    {
        abort_unless($path && ! str_contains($path, '..'), 404);
        $file = self::file($path);
        abort_unless(is_file($file), 404);

        return response()->file($file, ['X-Content-Type-Options' => 'nosniff'])
            ->setPrivate()->setMaxAge(0)->setEtag(hash('sha256', $path.filemtime($file).filesize($file)));
    }
}
