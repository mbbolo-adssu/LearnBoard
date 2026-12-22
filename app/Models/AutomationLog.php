<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AutomationLog extends Model
{
    public $timestamps = false;

    protected $fillable = ['automation_id', 'board_item_id', 'status', 'message', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function automation(): BelongsTo { return $this->belongsTo(Automation::class); }
    public function item(): BelongsTo { return $this->belongsTo(BoardItem::class, 'board_item_id'); }
}
