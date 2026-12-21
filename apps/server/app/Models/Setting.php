<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Guarded([])]
class Setting extends Model
{
    use HasUuids;

    protected static ?array $brandCache = null;

    protected static function booted(): void
    {
        static::saved(fn () => self::clearBrandCache());
        static::deleted(fn () => self::clearBrandCache());
    }

    public static function getValue(string $key, $default = null)
    {
        $setting = self::where('key', $key)->first();

        return $setting ? $setting->value : $default;
    }

    public static function setValue(string $key, $value): void
    {
        self::updateOrCreate(['key' => $key], ['value' => (string) $value]);
        self::clearBrandCache();
    }

    public static function getBrandSettings(): array
    {
        if (self::$brandCache !== null) {
            return self::$brandCache;
        }

        try {
            $rows = self::whereIn('key', ['app_name', 'app_slogan', 'app_logo_path', 'office_name', 'mobile_api_base_url'])
                ->pluck('value', 'key')
                ->toArray();
        } catch (\Throwable $e) {
            $rows = [];
        }

        $logoPath = ! empty($rows['app_logo_path']) ? $rows['app_logo_path'] : null;
        $rawApiUrl = trim((string) ($rows['mobile_api_base_url'] ?? ''));

        return self::$brandCache = [
            'name' => ! empty($rows['app_name']) ? $rows['app_name'] : 'Presensi Makerindo',
            'slogan' => ! empty($rows['app_slogan']) ? $rows['app_slogan'] : 'Sistem Presensi GPS & Foto Makerindo',
            'logo_path' => $logoPath,
            'logo_url' => $logoPath ? asset($logoPath) : null,
            'office_name' => ! empty($rows['office_name']) ? $rows['office_name'] : 'Kantor PT Makerindo Prima Solusi',
            'api_base_url' => $rawApiUrl !== '' ? $rawApiUrl : null,
        ];
    }

    public static function clearBrandCache(): void
    {
        self::$brandCache = null;
    }
}
