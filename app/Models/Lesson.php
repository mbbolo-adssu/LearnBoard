<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lesson extends Model
{
    use \App\Models\Concerns\HasAttachments;

    public const TYPES = ['text' => 'Text', 'video' => 'Video', 'link' => 'Link', 'file' => 'File', 'embed' => 'Embed'];

    protected $fillable = ['module_id', 'title', 'type', 'body', 'url', 'file_path', 'file_name', 'position'];

    public function module(): BelongsTo { return $this->belongsTo(Module::class); }
    public function completions(): HasMany { return $this->hasMany(LessonCompletion::class); }

    public function isCompletedBy(User $user): bool
    {
        return $this->completions()->where('user_id', $user->id)->exists();
    }

    /** Turns YouTube/Vimeo page links into embeddable player URLs. */
    public function embedUrl(): ?string
    {
        return $this->videoEmbedUrl() ?? (str_starts_with((string) $this->url, 'https://') ? $this->url : null);
    }

    /** Player address for YouTube (watch, youtu.be, Shorts, live, embed), Vimeo and Google Drive links; null for other sites. */
    public function videoEmbedUrl(): ?string
    {
        $url = (string) $this->url;
        if (preg_match('~(?:youtube\.com/(?:watch\?(?:.*&)?v=|shorts/|live/|embed/)|youtu\.be/)([\w-]{11})~', $url, $m)) {
            return 'https://www.youtube-nocookie.com/embed/'.$m[1];
        }
        if (preg_match('~vimeo\.com/(?:video/)?(\d+)~', $url, $m)) {
            return 'https://player.vimeo.com/video/'.$m[1];
        }
        if (preg_match('~drive\.google\.com/(?:file/d/|open\?id=)([\w-]{20,})~', $url, $m)) {
            return 'https://drive.google.com/file/d/'.$m[1].'/preview';
        }

        return null;
    }
}
