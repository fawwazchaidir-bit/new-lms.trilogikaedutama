<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class NotificationSetting extends Model
{
    protected $fillable = ['key', 'value', 'type', 'group', 'label', 'description'];

    /**
     * Get a setting value by key
     *
     * @param bool $remember false = hanya BACA cache (jangan mengisinya): dipakai mode --dry-run. (Cache database tetap menghapus entri kedaluwarsa saat dibaca; itu perilaku Laravel, bukan penulisan data aplikasi.)
     */
    public static function getValue(string $key, $default = null, bool $remember = true)
    {
        $setting = $remember
            ? Cache::remember('notif_setting_' . $key, 3600, function () use ($key) {
                return static::where('key', $key)->first();
            })
            : (Cache::get('notif_setting_' . $key) ?? static::where('key', $key)->first());

        if (!$setting) return $default;

        return match ($setting->type) {
            'boolean' => (bool) $setting->value,
            'integer' => (int) $setting->value,
            default => $setting->value,
        };
    }

    /**
     * Set a setting value by key
     */
    public static function setValue(string $key, $value): void
    {
        static::where('key', $key)->update(['value' => (string) $value]);
        Cache::forget('notif_setting_' . $key);
    }

    /**
     * Check if a notification type is enabled
     */
    public static function isEnabled(string $key, bool $remember = true): bool
    {
        return (bool) static::getValue($key, true, $remember);
    }
}
