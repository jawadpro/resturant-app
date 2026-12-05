<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Cash the owner puts into the till (e.g. to cover a shortage). Not a sale, not profit.
    public function up(): void
    {
        if (! Schema::hasColumn('nights', 'topup')) {
            Schema::table('nights', function (Blueprint $table) {
                $table->decimal('topup', 12, 2)->nullable()->after('banked');
                $table->string('topup_note', 500)->nullable()->after('topup');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('nights', 'topup')) {
            Schema::table('nights', fn (Blueprint $table) => $table->dropColumn(['topup', 'topup_note']));
        }
    }
};
