<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsentRecord extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'given_by', 'purpose', 'version', 'granted', 'ip_address', 'user_agent', 'created_at'];

    protected function casts(): array
    {
        return ['granted' => 'boolean', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function giver(): BelongsTo { return $this->belongsTo(User::class, 'given_by'); }
}
