<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'return_photo')) {
                $table->string('return_photo')->nullable()->after('picked_up_at');
            }
            if (!Schema::hasColumn('orders', 'return_latitude')) {
                $table->decimal('return_latitude', 10, 7)->nullable()->after('return_photo');
            }
            if (!Schema::hasColumn('orders', 'return_longitude')) {
                $table->decimal('return_longitude', 10, 7)->nullable()->after('return_latitude');
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['return_photo', 'return_latitude', 'return_longitude']);
        });
    }
};
