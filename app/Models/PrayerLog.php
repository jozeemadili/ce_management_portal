<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrayerLog extends Model
{
    public const KINDS = ['prayed' => 'Prayed', 'answered' => 'Marked answered', 'closed' => 'Closed', 'reopened' => 'Reopened', 'added' => 'Put in the Prayer Room'];

    protected $fillable = ['prayer_request_id', 'user_id', 'kind', 'note'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
