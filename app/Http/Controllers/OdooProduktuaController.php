<?php

namespace App\Http\Controllers;

use App\Services\Odoo\OdooClient;
use App\Services\Odoo\OdooException;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OdooProduktuaController extends Controller
{
    // GET /produktuak: Odoo-ko produktuen zerrenda.
    public function index(Request $request, OdooClient $odoo): View
    {
        $domeinua = [];
        if ($request->filled('gehienez')) {
            $domeinua = [['list_price', '<=', (float) $request->query('gehienez')]];
        }

        try {
            $produktuak = $odoo->searchRead('product.product', $domeinua, ['name', 'default_code', 'list_price']);
        } catch (OdooException $e) {
            report($e);

            return view('produktuak.index', [
                'produktuak' => [],
                'errorea' => 'Ezin izan dira produktuak Odoo-tik kargatu. Saiatu berriro geroago.',
            ]);
        }

        return view('produktuak.index', ['produktuak' => $produktuak]);
    }
}
