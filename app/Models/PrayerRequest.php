<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A soul put in the Prayer Room for intercession. */
class PrayerRequest extends Model
{
    public const STATUSES = ['open' => 'Praying', 'answered' => 'Answered', 'closed' => 'Closed'];

    protected $fillable = ['member_id', 'church_id', 'need', 'status', 'prayed_count', 'last_prayed_at', 'requested_by', 'outcome', 'closed_by', 'closed_at'];

    protected $casts = ['last_prayed_at' => 'datetime', 'closed_at' => 'datetime'];

    public function member()
    {
        return $this->belongsTo(Member::class);
    }

    public function church()
    {
        return $this->belongsTo(Church::class);
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function logs()
    {
        return $this->hasMany(PrayerLog::class)->latest('id');
    }
}
