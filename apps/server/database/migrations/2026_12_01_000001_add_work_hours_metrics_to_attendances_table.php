<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            if (! Schema::hasColumn('attendances', 'late_minutes')) {
                $table->integer('late_minutes')->default(0)->after('is_late');
            }
            if (! Schema::hasColumn('attendances', 'work_duration_minutes')) {
                $table->integer('work_duration_minutes')->default(0)->after('late_minutes');
            }
            if (! Schema::hasColumn('attendances', 'shortage_minutes')) {
                $table->integer('shortage_minutes')->default(0)->after('work_duration_minutes');
            }
            if (! Schema::hasColumn('attendances', 'overtime_minutes')) {
                $table->integer('overtime_minutes')->default(0)->after('shortage_minutes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            foreach (['late_minutes', 'work_duration_minutes', 'shortage_minutes', 'overtime_minutes'] as $col) {
                if (Schema::hasColumn('attendances', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
