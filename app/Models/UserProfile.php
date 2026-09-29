<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserProfile extends Model
{
    protected $table = 'user_profiles';

    protected $fillable = [
        'user_id',
        'role',
        'selected_id',
        'selected_name',
        'selected_url',
        'state',
        'state_data',
        'subscription_enabled',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'selected_id' => 'integer',
        'subscription_enabled' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}
