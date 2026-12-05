<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsAppWebhookEvent extends Model
{
    protected $table = 'whatsapp_webhook_events';

    protected $fillable = [
        'event_hash',
        'object_type',
        'payload',
        'received_at',
    ];

    protected $hidden = ['payload'];

    protected $casts = [
        'payload' => 'encrypted:array',
        'received_at' => 'datetime',
    ];
}
