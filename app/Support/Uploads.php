<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

/** Stores uploads on the private disk under random names (#95). */
class Uploads
{
    public static function rule(): array
    {
        return ['nullable', 'file', 'max:'.config('learnboard.upload_max_kb'), 'mimes:'.config('learnboard.upload_mimes')];
    }

    /** @return array{0: string, 1: string} [path, original name] */
    public static function store(UploadedFile $file, string $folder): array
    {
        $name = preg_replace('/[^\w.\- ]+/u', '_', $file->getClientOriginalName());

        return [$file->store($folder, 'local'), mb_substr($name, 0, 200)];
    }
}
