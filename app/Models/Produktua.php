<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Produktua extends Model
{
    protected $table = 'produktuak';

    protected $fillable = ['izena', 'erreferentzia', 'prezioa', 'odoo_id'];
}
