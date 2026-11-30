<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Ajustes clave/valor. Las lecturas nunca lanzan excepción (por ejemplo, si la
 * migración aún no se ha corrido) para no romper el envío de correos ni el sitio.
 */
class Setting extends Model
{
    protected $fillable = ['key', 'value'];

    public static function get(string $key, mixed $default = null): mixed
    {
        try {
            return Cache::remember("setting:{$key}", 3600, function () use ($key) {
                return static::where('key', $key)->value('value');
            }) ?? $default;
        } catch (\Throwable) {
            return $default;
        }
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = static::get($key);

        return $value === null ? $default : in_array((string) $value, ['1', 'true', 'on'], true);
    }

    public static function set(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value]);
        Cache::forget("setting:{$key}");
    }
}
