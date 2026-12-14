<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisitorLocationLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'visitor_id',
        'lat',
        'lng',
        'event_type',
        'is_at_destination',
        'recorded_at',
    ];

    protected $casts = [
        'lat' => 'float',
        'lng' => 'float',
        'is_at_destination' => 'boolean',
        'recorded_at' => 'datetime',
    ];

    public function visitor(): BelongsTo
    {
        return $this->belongsTo(Visitor::class, 'visitor_id');
    }
}
