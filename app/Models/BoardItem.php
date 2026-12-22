<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BoardItem extends Model
{
    use SoftDeletes;

    protected $fillable = ['board_id', 'board_group_id', 'title', 'position', 'created_by'];

    public function board(): BelongsTo { return $this->belongsTo(Board::class); }
    public function group(): BelongsTo { return $this->belongsTo(BoardGroup::class, 'board_group_id'); }
    public function values(): HasMany { return $this->hasMany(BoardItemValue::class); }
    public function updates(): HasMany { return $this->hasMany(BoardItemUpdate::class)->latest(); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function value(BoardColumn|int|null $column): ?string
    {
        if ($column === null) {
            return null;
        }
        $id = $column instanceof BoardColumn ? $column->id : $column;

        return $this->values->firstWhere('board_column_id', $id)?->value;
    }

    public function setValue(BoardColumn $column, mixed $raw): ?string
    {
        $value = $column->normalize($raw);
        $this->values()->updateOrCreate(['board_column_id' => $column->id], ['value' => $value]);
        $this->unsetRelation('values');

        return $value;
    }
}
