<?php

namespace App\Models;

use App\Support\Decimal;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use UsesUtcTimestamps;

    protected $fillable = ['key', 'value'];

    public static function vipPointValueInCents(): ?int
    {
        return Decimal::hundredths(self::where('key', 'vip_point_value')->value('value') ?? '1');
    }
}
