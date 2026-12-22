<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DiscussionPost extends Model
{
    use SoftDeletes;

    protected $fillable = ['discussion_thread_id', 'parent_id', 'user_id', 'body'];

    public function thread(): BelongsTo { return $this->belongsTo(DiscussionThread::class, 'discussion_thread_id'); }
    public function author(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }
}
