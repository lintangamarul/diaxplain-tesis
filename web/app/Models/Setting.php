<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class Setting extends Model
{
    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'key',
        'value',
    ];

    public static function getValue(string $key, mixed $default = null): mixed
    {
        try {
            $row = static::query()->find($key);
            return $row !== null ? $row->value : $default;
        } catch (\Throwable) {
            return $default;
        }
    }

    public static function setValue(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => is_array($value) ? json_encode($value) : (string) $value]
        );
    }

    public static function getSecret(string $key, string $default = ''): string
    {
        $raw = (string) static::getValue($key, '');
        if ($raw === '') {
            return $default;
        }

        if (str_starts_with($raw, 'enc:')) {
            try {
                return Crypt::decryptString(substr($raw, 4));
            } catch (\Throwable) {
                return $default;
            }
        }

        // Legacy plaintext fallback
        return $raw;
    }

    public static function setSecret(string $key, string $value): void
    {
        $clean = trim($value);
        if ($clean === '') {
            static::setValue($key, '');
            return;
        }

        static::setValue($key, 'enc:' . Crypt::encryptString($clean));
    }
}

