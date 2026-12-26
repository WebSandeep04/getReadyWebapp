<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'buyer_id',
        'buyer_name',
        'buyer_phone',
        'total_amount',
        'security_amount',
        'status',
        'delivery_address',
        'delivery_city',
        'delivery_state',
        'delivery_pincode',
        'rental_from',
        'rental_to',
        'has_rental_items',
        'has_purchase_items',
        'is_security_returned',
        'security_absorbed_into_purchase',
        'is_seller_paid',
        'seller_paid_at',
        'return_reason',
        'return_details',
        'return_images',
        'admin_rejection_reason',
        'delivered_at',
        'return_date',
        'pickup_photo',
        'pickup_latitude',
        'pickup_longitude',
        'picked_up_at',
        'return_photo',
        'return_latitude',
        'return_longitude',
        'returned_to_seller_at',
    ];

    protected $casts = [
        'rental_from' => 'date',
        'rental_to' => 'date',
        'has_rental_items' => 'boolean',
        'has_purchase_items' => 'boolean',
        'security_returned_at' => 'datetime',
        'is_security_returned' => 'boolean',
        'security_absorbed_into_purchase' => 'boolean',
        'is_seller_paid' => 'boolean',
        'seller_paid_at' => 'datetime',
        'return_images' => 'array',
        'delivered_at' => 'datetime',
        'return_date' => 'date',
        'picked_up_at' => 'datetime',
        'returned_to_seller_at' => 'datetime',
    ];

    public function buyer()
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function shipments()
    {
        return $this->hasMany(Shipment::class);
    }

    public function extensions()
    {
        return $this->hasMany(OrderExtension::class);
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    public function pickup()
    {
        return $this->hasOne(OrderPickup::class);
    }

    public function pickups()
    {
        return $this->hasMany(OrderPickup::class);
    }
}
