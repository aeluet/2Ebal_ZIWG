<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bezeroak', function (Blueprint $table) {
            // zain / baieztatua / huts. String arrunta (ez enum): MySQL-en eta SQLite-n berdin dabil.
            $table->string('egoera')->default('zain')->after('odoo_id');
        });
    }

    public function down(): void
    {
        Schema::table('bezeroak', function (Blueprint $table) {
            $table->dropColumn('egoera');
        });
    }
};
