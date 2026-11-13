<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('produktuak', function (Blueprint $table) {
            $table->id();
            $table->string('izena');
            $table->string('erreferentzia')->unique(); // Odoo-ko default_code
            $table->decimal('prezioa', 10, 2);
            $table->unsignedBigInteger('odoo_id')->nullable()->unique(); // product.product-en id-a
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('produktuak');
    }
};
