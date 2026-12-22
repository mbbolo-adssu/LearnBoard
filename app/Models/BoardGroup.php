<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BoardGroup extends Model
{
    protected $fillable = ['board_id', 'title', 'color', 'position'];

    public function board(): BelongsTo { return $this->belongsTo(Board::class); }
    public function items(): HasMany { return $this->hasMany(BoardItem::class)->orderBy('position'); }
}
