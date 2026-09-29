<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CatalogItem extends Model
{
    protected $table = 'catalog_items';

    protected $fillable = [
        'type',
        'name',
        'url_path',
        'raw_title',
        'is_active',
        'last_verified_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'last_verified_at' => 'datetime',
    ];
}
