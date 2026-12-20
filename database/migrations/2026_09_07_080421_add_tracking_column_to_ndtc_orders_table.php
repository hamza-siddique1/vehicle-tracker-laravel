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
        Schema::table('ndtc_orders', function (Blueprint $table) {
            $after = 'ready_to_finalize';
            foreach ([
                'is_aging' => fn () => $table->boolean('is_aging')->default(false),
                'aging_since' => fn () => $table->timestamp('aging_since')->nullable(),
                'ready_for_documents_at' => fn () => $table->timestamp('ready_for_documents_at')->nullable(),
                'ready_to_finalize_at' => fn () => $table->timestamp('ready_to_finalize_at')->nullable(),
            ] as $column => $define) {
                if (! Schema::hasColumn('ndtc_orders', $column)) {
                    $define()->after($after);
                }
                $after = $column;
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ndtc_orders', function (Blueprint $table) {
            //
        });
    }
};
