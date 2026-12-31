<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Support\Facades\Cache;

#[Fillable(['key', 'value'])]
class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    private const CACHE_KEY = 'hr.settings';

    /**
     * Read a setting, falling back to config/hr.php.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $stored = Cache::rememberForever(self::CACHE_KEY, fn () => self::query()->pluck('value', 'key')->all());

        return $stored[$key] ?? config("hr.{$key}", $default);
    }

    public static function put(string $key, mixed $value): void
    {
        self::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<int, int>
     */
    public static function weekendDays(): array
    {
        return collect(explode(',', (string) self::get('weekend_days')))
            ->filter(fn (string $day) => $day !== '')
            ->map(fn (string $day) => (int) $day)
            ->all();
    }

    public static function breakAllowanceSeconds(): int
    {
        return (int) self::get('break_allowance_minutes') * 60;
    }
}
