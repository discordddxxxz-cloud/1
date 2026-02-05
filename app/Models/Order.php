<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $table = 'orders';

    protected $fillable = [
        'date',
        'time',
        'payment',
        'count',
        'furniture_id',
        'user_id'
    ];

    public function furniture()
    {
        return $this->belongsTo(\App\Models\Furniture::class);
    }

    public function user()
    {
        return $this->belongsTo(\App\Models\User::class);
    }
}