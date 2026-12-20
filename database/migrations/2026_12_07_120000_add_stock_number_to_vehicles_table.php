<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('vehicles', 'stock_number')) {
            return;
        }

        Schema::table('vehicles', function (Blueprint $table) {
            // unique also makes it fast to search; null until a number is assigned
            $table->unsignedBigInteger('stock_number')->nullable()->unique()->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropUnique(['stock_number']);
            $table->dropColumn('stock_number');
        });
    }
};
