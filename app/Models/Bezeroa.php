<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Bezeroa extends Model
{
    // Bezeroa::factory() erabili ahal izateko (BezeroaFactory).
    use HasFactory;

    // Laravel-ek "bezeroas" asmatuko luke; taularen izena guk esaten diogu.
    protected $table = 'bezeroak';

    protected $fillable = ['izena', 'emaila', 'telefonoa', 'odoo_id'];
}
