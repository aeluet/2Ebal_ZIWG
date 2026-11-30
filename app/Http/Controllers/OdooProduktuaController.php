<?php

namespace App\Http\Controllers;

use App\Http\Requests\BilatuProduktuakRequest;
use App\Services\Odoo\OdooClient;
use App\Services\Odoo\OdooException;
use Illuminate\View\View;

class OdooProduktuaController extends Controller
{
    // GET /produktuak: Odoo-ko produktuen zerrenda.
    // BilatuProduktuakRequest-ek iragazkiak balidatzen ditu Odoo-ri deitu aurretik.
    public function index(BilatuProduktuakRequest $request, OdooClient $odoo): View
    {
        $domeinua = [];
        if ($request->filled('bilatu')) {
            $domeinua[] = ['name', 'ilike', $request->query('bilatu')];
        }
        if ($request->filled('gehienez')) {
            $domeinua[] = ['list_price', '<=', (float) $request->query('gehienez')];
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
