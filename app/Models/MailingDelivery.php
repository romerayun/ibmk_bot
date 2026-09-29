<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MailingDelivery extends Model
{
    protected $table = 'mailing_deliveries';

    protected $fillable = [
        'user_id',
        'schedule_date',
        'target_url',
        'content_hash',
        'status',
        'retry_count',
        'last_error',
        'sent_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'schedule_date' => 'date:Y-m-d',
        'retry_count' => 'integer',
        'sent_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}
