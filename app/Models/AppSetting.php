<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Key/value settings, e.g. AppSetting::get('birthday_sms', [...defaults]). */
class AppSetting extends Model
{
    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['key', 'value', 'updated_by'];
    protected $casts = ['value' => 'array'];

    public static function get(string $key, $default = null)
    {
        $row = static::find($key);
        if (!$row) {
            return $default;
        }

        return is_array($default) && is_array($row->value) ? $row->value + $default : $row->value;
    }

    public static function put(string $key, $value, ?int $userId = null): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $userId]);
    }
}
