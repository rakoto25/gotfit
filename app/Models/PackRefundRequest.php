<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PackRefundRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'pack_id', 'requested_by', 'resolved_by', 'reason', 'status', 'retention_rate',
        'refund_amount', 'retained_amount', 'stripe_refund_id', 'admin_note', 'resolved_at',
    ];

    protected $casts = [
        'retention_rate' => 'decimal:2',
        'refund_amount' => 'integer',
        'retained_amount' => 'integer',
        'resolved_at' => 'datetime',
    ];

    public function pack()
    {
        return $this->belongsTo(Pack::class);
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function resolver()
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
