<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // "Paid from" was a fixed list (till, bank, owner). MFD now has one option per owner ("owner_ron", "owner_lonnie"),
    // so it becomes plain text; the app checks the value against config('books.paid_from').
    public function up(): void
    {
        Schema::table('expenses', fn (Blueprint $table) => $table->string('paid_from', 40)->default('till')->change());
    }

    public function down(): void
    {
        // Keep the column as text: rows may already hold the per-owner values.
    }
};
