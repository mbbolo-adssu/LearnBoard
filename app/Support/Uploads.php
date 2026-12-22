<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Stores uploads under random names on the private uploads disk (#95): storage/app/private, or object
 * storage when a bucket is configured (config filesystems.uploads). Files are only served through
 * FileController / ProfileController after an access check.
 */
class Uploads
{
    public static function rule(): array
    {
        return ['nullable', 'file', 'max:'.config('learnboard.upload_max_kb'), 'mimes:'.config('learnboard.upload_mimes')];
    }

    public static function diskName(): string
    {
        return (string) config('filesystems.uploads', 'local');
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(self::diskName());
    }

    /** @return array{0: string, 1: string} [path, original name] */
    public static function store(UploadedFile $file, string $folder): array
    {
        $name = preg_replace('/[^\w.\- ]+/u', '_', $file->getClientOriginalName());

        return [$file->store($folder, self::diskName()), mb_substr($name, 0, 200)];
    }

    /**
     * Run $fn with a path on this server's disk: the file itself on the local disk, or a temporary copy
     * of the stored object (deleted afterwards). For readers that need a real file, like previews.
     */
    public static function withLocalCopy(string $path, callable $fn): mixed
    {
        $disk = self::disk();
        if (self::diskName() === 'local' || method_exists($disk, 'getAdapter') && $disk->getAdapter() instanceof \League\Flysystem\Local\LocalFilesystemAdapter) {
            return $fn($disk->path($path));
        }
        $tmp = tempnam(sys_get_temp_dir(), 'lb-');
        try {
            $in = $disk->readStream($path);
            $out = fopen($tmp, 'wb');
            stream_copy_to_stream($in, $out);
            fclose($out);
            is_resource($in) && fclose($in);

            return $fn($tmp);
        } finally {
            @unlink($tmp);
        }
    }
}
