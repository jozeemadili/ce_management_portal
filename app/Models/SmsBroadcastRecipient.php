<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One person a General SMS went to, with its delivery status. */
class SmsBroadcastRecipient extends Model
{
    public const STATUS_LABELS = [
        'queued' => 'Waiting',
        'sent' => 'Sent',
        'pending' => 'Pending',
        'delivered' => 'Delivered',
        'undelivered' => 'Not delivered',
        'failed' => 'Failed',
    ];

    protected $fillable = ['sms_broadcast_id', 'member_id', 'name', 'phone', 'message', 'status', 'request_id', 'error', 'checked_at'];

    protected $casts = ['checked_at' => 'datetime'];

    public function broadcast()
    {
        return $this->belongsTo(SmsBroadcast::class, 'sms_broadcast_id');
    }
}
