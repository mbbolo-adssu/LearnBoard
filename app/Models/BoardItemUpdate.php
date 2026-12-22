<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BoardItemUpdate extends Model
{
    protected $fillable = ['board_item_id', 'user_id', 'body', 'file_path', 'file_name'];

    public function item(): BelongsTo { return $this->belongsTo(BoardItem::class, 'board_item_id'); }
    public function author(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }
}
