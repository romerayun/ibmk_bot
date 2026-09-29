<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ScheduleCache extends Model
{
    protected $table = 'schedule_cache';
    public $timestamps = false;

    protected $fillable = [
        'target_type',
        'url_path',
        'schedule_date',
        'raw_title',
        'source_updated_at',
        'lessons_json',
        'content_hash',
        'is_empty_day',
        'fetched_at',
    ];

    protected $casts = [
        'schedule_date' => 'date:Y-m-d',
        'is_empty_day' => 'boolean',
        'fetched_at' => 'datetime',
    ];
}
