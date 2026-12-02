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
        if (Schema::hasTable('visitor_logs') && !Schema::hasColumn('visitor_logs', 'customer_profile')) {
            Schema::table('visitor_logs', function (Blueprint $table) {
                $table->string('customer_profile')->nullable()->after('customer_name');
            });
        }

        if (Schema::hasTable('tables') && !Schema::hasColumn('tables', 'customer_profile')) {
            Schema::table('tables', function (Blueprint $table) {
                $table->string('customer_profile')->nullable()->after('status');
            });
        }

        if (Schema::hasTable('waitlists') && !Schema::hasColumn('waitlists', 'customer_profile')) {
            Schema::table('waitlists', function (Blueprint $table) {
                $table->string('customer_profile')->nullable()->after('customer_name');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('visitor_logs') && Schema::hasColumn('visitor_logs', 'customer_profile')) {
            Schema::table('visitor_logs', function (Blueprint $table) {
                $table->dropColumn('customer_profile');
            });
        }

        if (Schema::hasTable('tables') && Schema::hasColumn('tables', 'customer_profile')) {
            Schema::table('tables', function (Blueprint $table) {
                $table->dropColumn('customer_profile');
            });
        }

        if (Schema::hasTable('waitlists') && Schema::hasColumn('waitlists', 'customer_profile')) {
            Schema::table('waitlists', function (Blueprint $table) {
                $table->dropColumn('customer_profile');
            });
        }
    }
};
