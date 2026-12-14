<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Visitor extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'resident_id',
        'host_name',
        'visitor_name',
        'contact_number',
        'pin',
        'access_token',
        'purpose',
        'validity',
        'arrival_time',
        'exit_time',
        'status',
        'plate_number',
        'type',
        'visitor_address',
        'guard_id',
        'guard_name',
        'current_lat',
        'current_lng',
        'last_ping_at',
        'is_at_destination',
        'house_arrived_at',
        'left_house_at',
    ];

    protected $casts = [
        'last_ping_at' => 'datetime',
        'is_at_destination' => 'boolean',
        'current_lat' => 'float',
        'current_lng' => 'float',
    ];

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resident_id');
    }

    // Not named guard(): that would override Model::guard(array $guarded).
    public function guardUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guard_id');
    }

    public function locationLogs(): HasMany
    {
        return $this->hasMany(VisitorLocationLog::class, 'visitor_id')->orderBy('recorded_at');
    }
}
