<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrayerSession extends Model
{
    protected $fillable = ['user_id', 'member_id', 'church_id', 'minutes', 'started_at', 'ends_at', 'ended_at', 'seconds_prayed', 'completed', 'source'];

    protected $casts = [
        'started_at' => 'datetime',
        'ends_at' => 'datetime',
        'ended_at' => 'datetime',
        'completed' => 'boolean',
        'minutes' => 'int',
        'seconds_prayed' => 'int',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function member()
    {
        return $this->belongsTo(Member::class);
    }

    public function church()
    {
        return $this->belongsTo(Church::class);
    }
}
