<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Program extends Model
{
    protected $fillable = ['department_id', 'code', 'name'];

    protected function casts(): array
    {
        return [];
    }

    public function department(): BelongsTo { return $this->belongsTo(Department::class); }
    public function courses(): HasMany { return $this->hasMany(Course::class); }
}
