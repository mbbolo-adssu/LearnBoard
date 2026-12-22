<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['key', 'value'];

    /** Keys whose values are stored encrypted. */
    private const SECRET = ['ai.api_key'];

    public static function get(string $key, ?string $default = null): ?string
    {
        $all = Cache::rememberForever('settings', fn () => self::pluck('value', 'key')->all());
        $value = $all[$key] ?? null;
        if ($value !== null && in_array($key, self::SECRET, true)) {
            try {
                $value = decrypt($value);
            } catch (\Throwable) {
                $value = null;
            }
        }

        return $value ?? $default;
    }

    public static function put(string $key, ?string $value): void
    {
        if ($value !== null && in_array($key, self::SECRET, true)) {
            $value = encrypt($value);
        }
        self::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('settings');
    }
}
