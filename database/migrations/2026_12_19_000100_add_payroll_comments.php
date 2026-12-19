<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Payslip comments: a message for all staff on the pay period, and a comment for one person on their line.
    public function up(): void
    {
        if (! Schema::hasColumn('payroll_periods', 'message')) {
            Schema::table('payroll_periods', fn (Blueprint $table) => $table->text('message')->nullable());
        }
        if (! Schema::hasColumn('payroll_lines', 'comment')) {
            Schema::table('payroll_lines', fn (Blueprint $table) => $table->string('comment', 500)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payroll_lines', 'comment')) Schema::table('payroll_lines', fn (Blueprint $table) => $table->dropColumn('comment'));
        if (Schema::hasColumn('payroll_periods', 'message')) Schema::table('payroll_periods', fn (Blueprint $table) => $table->dropColumn('message'));
    }
};
