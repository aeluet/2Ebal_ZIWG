<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Bezeroa extends Model
{
    // Bezeroa::factory() erabili ahal izateko (BezeroaFactory).
    use HasFactory;

    // egoera zutabearen balio posibleak.
    const ZAIN = 'zain';             // gorde da, Odoo-ra bidaltzeko zain
    const BAIEZTATUA = 'baieztatua'; // Odoo-n sortuta, odoo_id-arekin
    const HUTS = 'huts';             // saiakera guztiek huts egin dute

    // Laravel-ek "bezeroas" asmatuko luke; taularen izena guk esaten diogu.
    protected $table = 'bezeroak';

    protected $fillable = ['izena', 'emaila', 'telefonoa', 'odoo_id', 'egoera'];
}
