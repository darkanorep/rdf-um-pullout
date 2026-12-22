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
        Schema::table('bonded_warehouses', function (Blueprint $table) {
            $table->dropForeign('bonded_warehouses_transferred_to_foreign');

            $table->foreign('transferred_to')
                ->references('id')
                ->on('warehouses')
                ->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bonded_warehouses', function (Blueprint $table) {
            $table->dropForeign('bonded_warehouses_transferred_to_foreign');

            $table->foreign('transferred_to')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });
    }
};
