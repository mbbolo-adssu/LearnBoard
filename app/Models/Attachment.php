<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** A file attached to a lesson, assignment or quiz. Stored on the private disk; served only by FileController. */
class Attachment extends Model
{
    protected $fillable = ['attachable_type', 'attachable_id', 'user_id', 'name', 'path', 'mime', 'size', 'position'];

    /** File types shown with their own icon colour, by extension. */
    public const KINDS = [
        'pdf' => ['PDF', ['pdf']],
        'slides' => ['Slides', ['ppt', 'pptx', 'pps', 'ppsx', 'odp', 'key']],
        'doc' => ['Document', ['doc', 'docx', 'odt', 'rtf', 'pages']],
        'sheet' => ['Spreadsheet', ['xls', 'xlsx', 'ods', 'csv', 'numbers']],
        'image' => ['Image', ['png', 'jpg', 'jpeg', 'gif', 'webp']],
        'video' => ['Video', ['mp4', 'webm', 'mov']],
        'audio' => ['Audio', ['mp3', 'wav', 'm4a', 'ogg']],
        'archive' => ['Archive', ['zip', 'rar', '7z']],
        'text' => ['Text', ['txt', 'md']],
    ];

    /** Opened in the browser instead of downloaded. */
    public const PREVIEW = ['pdf', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'mp3', 'wav', 'm4a', 'ogg'];

    /** Video files are refused on upload: videos are shared as links. */
    public const VIDEO_EXTS = ['mp4', 'm4v', 'mov', 'qt', 'webm', 'avi', 'mkv', 'wmv', 'flv', 'mpg', 'mpeg', '3gp'];

    public function attachable(): MorphTo { return $this->morphTo(); }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    public function ext(): string
    {
        return strtolower(pathinfo($this->name, PATHINFO_EXTENSION));
    }

    public function kind(): string
    {
        foreach (self::KINDS as $kind => [, $exts]) {
            if (in_array($this->ext(), $exts, true)) {
                return $kind;
            }
        }

        return 'file';
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind()][0] ?? 'File';
    }

    public function previewable(): bool
    {
        return in_array($this->ext(), self::PREVIEW, true);
    }

    public function sizeLabel(): string
    {
        $b = (int) $this->size;

        return match (true) {
            $b <= 0 => '',
            $b < 1024 => $b.' B',
            $b < 1048576 => round($b / 1024).' KB',
            default => round($b / 1048576, 1).' MB',
        };
    }

    /** Shown in the preview dialog: PDF, images, audio, and Word, PowerPoint, Excel, CSV and text as their text. */
    public function canPreview(): bool
    {
        return \App\Support\FilePreview::supports($this->name);
    }

    public function previewUrl(): string
    {
        return route('files.preview', ['attachment', $this->id]);
    }

    public function url(bool $inline = false): string
    {
        return route('files.download', ['attachment', $this->id] + ($inline ? ['inline' => 1] : []));
    }
}
