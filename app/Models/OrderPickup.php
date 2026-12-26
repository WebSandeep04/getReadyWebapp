<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrderPickup extends Model
{
    use HasFactory;

    protected $table = 'order_pickups';

    protected $fillable = [
        'order_id',
        'buyer_id',
        'seller_id',
        'pickup_photo',
        'pickup_latitude',
        'pickup_longitude',
        'picked_up_at',
        'return_photo',
        'return_latitude',
        'return_longitude',
        'returned_at',
        'status',
    ];

    protected $casts = [
        'picked_up_at' => 'datetime',
        'returned_at' => 'datetime',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function buyer()
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function seller()
    {
        return $this->belongsTo(User::class, 'seller_id');
    }
}
