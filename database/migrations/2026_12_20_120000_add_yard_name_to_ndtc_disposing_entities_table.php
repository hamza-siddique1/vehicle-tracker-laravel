<?php

use App\Models\NdtcDisposingEntity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// `name` becomes the company only (Copart / IAA); the display name is built from name + state + yard_name.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('ndtc_disposing_entities', 'yard_name')) {
            return;
        }

        Schema::table('ndtc_disposing_entities', function (Blueprint $t) {
            $t->dropUnique(['name']);
            $t->string('yard_name')->nullable()->after('name');
        });

        // split old combined names like "Copart - NY - Newburgh"
        NdtcDisposingEntity::where('name', 'like', '% - % - %')->each(function ($e) {
            if (preg_match('/^(.+?) - ([A-Z]{2}) - (.+)$/', $e->name, $m)) {
                $e->update(['name' => $m[1], 'yard_name' => $m[3], 'state' => $e->state ?: $m[2]]);
            }
        });

        Schema::table('ndtc_disposing_entities', function (Blueprint $t) {
            $t->unique(['name', 'state', 'yard_name']);
        });
    }

    public function down(): void
    {
        Schema::table('ndtc_disposing_entities', function (Blueprint $t) {
            $t->dropUnique(['name', 'state', 'yard_name']);
            $t->dropColumn('yard_name');
        });
    }
};
