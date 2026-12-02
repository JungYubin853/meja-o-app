<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('visitor_logs', function (Blueprint $table) {
            if (!Schema::hasColumn('visitor_logs', 'deleted_at')) {
                $table->softDeletes();
            }
            if (!Schema::hasColumn('visitor_logs', 'deleted_by')) {
                $table->string('deleted_by')->nullable()->after('deleted_at');
            }
            if (!Schema::hasColumn('visitor_logs', 'delete_reason')) {
                $table->text('delete_reason')->nullable()->after('deleted_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('visitor_logs', function (Blueprint $table) {
            if (Schema::hasColumn('visitor_logs', 'delete_reason')) {
                $table->dropColumn('delete_reason');
            }
            if (Schema::hasColumn('visitor_logs', 'deleted_by')) {
                $table->dropColumn('deleted_by');
            }
            if (Schema::hasColumn('visitor_logs', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });
    }
};
