<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Produktua extends Model
{
    // Produktua::factory() erabili ahal izateko (ProduktuaFactory).
    use HasFactory;

    protected $table = 'produktuak';

    protected $fillable = ['izena', 'erreferentzia', 'prezioa', 'odoo_id'];
}
