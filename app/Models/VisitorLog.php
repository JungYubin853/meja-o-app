<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class VisitorLog extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'outlet_id',
        'table_id',
        'table_number',
        'customer_name',
        'customer_profile',
        'phone',
        'pax',
        'started_at',
        'ended_at',
        'time_elapsed',
        'created_by',
        'deleted_by',
        'delete_reason',
    ];

    public function outlet()
    {
        return $this->belongsTo(Outlet::class);
    }

    public function table()
    {
        return $this->belongsTo(Table::class);
    }

    public function errorReport()
    {
        return $this->hasOne(ErrorReport::class);
    }
}