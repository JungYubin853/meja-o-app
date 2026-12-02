<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Table extends Model
{
    protected $fillable = [
        'outlet_id',
        'floor_id',
        'table_number',
        'status',
        'customer_profile',
        'capacity',
        'initial_pax',
        'additional_pax',
        'pax',
        'seated_time',
        'cleared_time',
        'shape',
        'grid_x',
        'grid_y',
        'width',
        'height',
        'created_by',
        'updated_by',
        'updated_by_user_id',
    ];

    protected $casts = [
        'seated_time' => 'datetime',
        'cleared_time' => 'datetime',
    ];

    public function outlet()
    {
        return $this->belongsTo(Outlet::class);
    }

    public function floor()
    {
        return $this->belongsTo(Floor::class);
    }
}