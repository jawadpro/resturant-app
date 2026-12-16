<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // "Bonus or other payments": an extra amount added to a person's gross pay for the period.
    public function up(): void
    {
        if (! Schema::hasColumn('payroll_lines', 'bonus')) {
            Schema::table('payroll_lines', fn (Blueprint $table) => $table->decimal('bonus', 12, 2)->default(0)->after('late_fine'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payroll_lines', 'bonus')) {
            Schema::table('payroll_lines', fn (Blueprint $table) => $table->dropColumn('bonus'));
        }
    }
};
