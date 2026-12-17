<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A General SMS sent to a group of members (Communication > General SMS). */
class SmsBroadcast extends Model
{
    protected $fillable = ['user_id', 'church_id', 'audience', 'message', 'recipients', 'sent', 'delivered', 'failed', 'status', 'result'];

    protected $casts = ['audience' => 'array', 'recipients' => 'int', 'sent' => 'int', 'delivered' => 'int', 'failed' => 'int'];

    public function sender()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function people()
    {
        return $this->hasMany(SmsBroadcastRecipient::class);
    }

    public function church()
    {
        return $this->belongsTo(Church::class);
    }
}
