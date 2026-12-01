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
        Schema::create('monthly_attendances', function (Blueprint $table) {
            $table->unsignedInteger('work_minutes')->default(0)->after('target_month');
            $table->unsignedInteger('overtime')->default(0)->after('work_minutes');
            $table->unsignedInteger('late_count')->default(0)->after('overtime');
            $table->unsignedInteger('early_leave_count')->default(0)->after('late_count');
            $table->unsignedInteger('long_work_count')->default(0)->after('early_leave_count');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('monthly_attendances', function (Blueprint $table) {
            $table->dropColumn([
                'work_minutes',
                'overtime',
                'late_count',
                'early_leave_count',
                'long_work_count',
            ]);
        });
    }
};
