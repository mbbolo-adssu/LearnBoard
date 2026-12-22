<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BoardItemValue extends Model
{
    protected $fillable = ['board_item_id', 'board_column_id', 'value'];

    public function item(): BelongsTo { return $this->belongsTo(BoardItem::class, 'board_item_id'); }
}
