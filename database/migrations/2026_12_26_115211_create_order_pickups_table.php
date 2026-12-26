<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_pickups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->onDelete('cascade');
            $table->foreignId('buyer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('seller_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('pickup_photo')->nullable();
            $table->decimal('pickup_latitude', 10, 7)->nullable();
            $table->decimal('pickup_longitude', 10, 7)->nullable();
            $table->timestamp('picked_up_at')->nullable();
            $table->string('return_photo')->nullable();
            $table->decimal('return_latitude', 10, 7)->nullable();
            $table->decimal('return_longitude', 10, 7)->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        // Backfill any existing pickup/return data from orders
        $existingOrders = DB::table('orders')
            ->whereNotNull('pickup_photo')
            ->orWhereNotNull('return_photo')
            ->get();

        foreach ($existingOrders as $ord) {
            $firstItem = DB::table('order_items')->where('order_id', $ord->id)->first();
            DB::table('order_pickups')->insert([
                'order_id' => $ord->id,
                'buyer_id' => $ord->buyer_id,
                'seller_id' => $firstItem ? $firstItem->seller_id : null,
                'pickup_photo' => $ord->pickup_photo,
                'pickup_latitude' => $ord->pickup_latitude,
                'pickup_longitude' => $ord->pickup_longitude,
                'picked_up_at' => $ord->picked_up_at,
                'return_photo' => $ord->return_photo,
                'return_latitude' => $ord->return_latitude,
                'return_longitude' => $ord->return_longitude,
                'returned_at' => $ord->returned_to_seller_at,
                'status' => $ord->return_photo ? 'returned' : ($ord->pickup_photo ? 'picked_up' : 'pending'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_pickups');
    }
};
