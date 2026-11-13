<?php

namespace App\Http\Controllers;

use App\Http\Requests\GordeProduktuaRequest;
use App\Models\Produktua;
use App\Services\Odoo\OdooClient;
use App\Services\Odoo\OdooException;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ProduktuaController extends Controller
{
    // GET /produktuak/sortu: formularioa.
    public function create(): View
    {
        return view('produktuak.create');
    }

    // POST /produktuak: produktua Odoo-n sortu eta lokalean gorde.
    public function store(GordeProduktuaRequest $request, OdooClient $odoo): RedirectResponse
    {
        $datuak = $request->validated();

        try {
            $odooId = $odoo->create('product.product', [
                'name' => $datuak['izena'],
                'default_code' => $datuak['erreferentzia'],
                'list_price' => (float) $datuak['prezioa'],
            ]);
        } catch (OdooException $e) {
            report($e);

            return back()
                ->withInput()
                ->with('errorea', 'Ezin izan da produktua Odoo-n sortu. Saiatu berriro geroago.');
        }

        Produktua::updateOrCreate(
            ['erreferentzia' => $datuak['erreferentzia']],
            [
                'izena' => $datuak['izena'],
                'prezioa' => $datuak['prezioa'],
                'odoo_id' => $odooId,
            ],
        );

        return redirect()
            ->route('produktuak.index')
            ->with('arrakasta', "{$datuak['izena']} produktua sortu da (Odoo id: {$odooId}).");
    }
}
