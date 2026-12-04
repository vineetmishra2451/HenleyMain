<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\SettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * @property int $id
 * @property string $group
 * @property string $key
 * @property string|null $value
 * @property string $type
 */
class Setting extends Model
{
    /** @use HasFactory<SettingFactory> */
    use HasFactory;

    protected $fillable = [
        'group',
        'key',
        'value',
        'type',
    ];

    protected static function booted(): void
    {
        static::saved(function (): void {
            \App\Support\SafeCache::flush(['settings']);
        });

        static::deleted(function (): void {
            \App\Support\SafeCache::flush(['settings']);
        });
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return \App\Support\SafeCache::remember(['settings'], "setting_{$key}", 86400, function () use ($key, $default) {
            $setting = static::where('key', $key)->first();
            if (! $setting) {
                return $default;
            }

            return match ($setting->type) {
                'integer', 'int' => (int) $setting->value,
                'boolean', 'bool' => filter_var($setting->value, FILTER_VALIDATE_BOOLEAN),
                'json', 'array' => json_decode((string) $setting->value, true),
                'float' => (float) $setting->value,
                default => $setting->value,
            };
        });
    }
}
