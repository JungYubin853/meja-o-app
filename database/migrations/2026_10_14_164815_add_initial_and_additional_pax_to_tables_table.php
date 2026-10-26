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
        Schema::table('tables', function (Blueprint $table) {
            if (!Schema::hasColumn('tables', 'initial_pax')) {
                $table->integer('initial_pax')->nullable()->after('capacity');
            }
            if (!Schema::hasColumn('tables', 'additional_pax')) {
                $table->integer('additional_pax')->default(0)->after('initial_pax');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tables', function (Blueprint $table) {
            $table->dropColumn(['initial_pax', 'additional_pax']);
        });
    }
};
