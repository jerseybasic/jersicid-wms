<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemSetting extends Model
{
    protected $fillable = ['key', 'value', 'group', 'description'];

    protected $casts = [
        'value' => 'string',
    ];

    public const MEMO = 'system_settings.all';

    protected static function booted(): void
    {
        static::saved(fn() => app()->forgetInstance(self::MEMO));
        static::deleted(fn() => app()->forgetInstance(self::MEMO));
    }

    public static function get(string $key, $default = null)
    {
        $all = self::allValues();

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public static function allValues(): array
    {
        return app(self::MEMO);
    }

    public static function set(string $key, $value, string $group = 'GENERAL', ?string $description = null)
    {
        return self::updateOrCreate(
            ['key' => $key],
            [
                'value' => $value,
                'group' => $group,
                'description' => $description,
            ]
        );
    }

    public static function getByGroup(string $group)
    {
        return self::where('group', $group)->pluck('value', 'key')->toArray();
    }
}
