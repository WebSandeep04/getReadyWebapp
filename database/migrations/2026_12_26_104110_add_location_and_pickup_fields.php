<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'latitude')) {
                $table->decimal('latitude', 10, 7)->nullable()->after('pincode');
            }
            if (!Schema::hasColumn('users', 'longitude')) {
                $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            }
        });

        Schema::table('clothes', function (Blueprint $table) {
            if (!Schema::hasColumn('clothes', 'latitude')) {
                $table->decimal('latitude', 10, 7)->nullable()->after('is_available');
            }
            if (!Schema::hasColumn('clothes', 'longitude')) {
                $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            }
            if (!Schema::hasColumn('clothes', 'location_name')) {
                $table->string('location_name')->nullable()->after('longitude');
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'pickup_photo')) {
                $table->string('pickup_photo')->nullable()->after('return_date');
            }
            if (!Schema::hasColumn('orders', 'pickup_latitude')) {
                $table->decimal('pickup_latitude', 10, 7)->nullable()->after('pickup_photo');
            }
            if (!Schema::hasColumn('orders', 'pickup_longitude')) {
                $table->decimal('pickup_longitude', 10, 7)->nullable()->after('pickup_latitude');
            }
            if (!Schema::hasColumn('orders', 'picked_up_at')) {
                $table->timestamp('picked_up_at')->nullable()->after('pickup_longitude');
            }
            if (!Schema::hasColumn('orders', 'returned_to_seller_at')) {
                $table->timestamp('returned_to_seller_at')->nullable()->after('picked_up_at');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude']);
        });

        Schema::table('clothes', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude', 'location_name']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'pickup_photo',
                'pickup_latitude',
                'pickup_longitude',
                'picked_up_at',
                'returned_to_seller_at',
            ]);
        });
    }
};
