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
        $bilatu = $request->query('bilatu');
        $gehienez = $request->query('gehienez');
        $domeinua = $this->iragazkiDomeinua($bilatu, $gehienez);

        try {
            $produktuak = $odoo->searchRead('product.product', $domeinua, ['name', 'default_code', 'list_price']);
        } catch (OdooException $e) {
            report($e);

            return view('produktuak.index', [
                'produktuak' => [],
                'bilatu' => $bilatu,
                'gehienez' => $gehienez,
                'errorea' => 'Ezin izan dira produktuak Odoo-tik kargatu. Saiatu berriro geroago.',
            ]);
        }

        return view('produktuak.index', [
            'produktuak' => $produktuak,
            'bilatu' => $bilatu,
            'gehienez' => $gehienez,
        ]);
    }

    // Iragazkietatik Odoo-ren domeinua eraiki. Baldintza bakoitza bere aldetik gehitzen da;
    // Odoo-k AND gisa elkartzen ditu. Iragazkirik ez → produktu guztiak.
    // gehienez (float): Odoo-ri zenbakia bidali behar zaio, ez '50' testua.
    private function iragazkiDomeinua(?string $bilatu, ?string $gehienez): array
    {
        $domeinua = [];

        if (filled($bilatu)) {
            $domeinua[] = ['name', 'ilike', $bilatu];
        }

        if (filled($gehienez)) {
            $domeinua[] = ['list_price', '<=', (float) $gehienez];
        }

        return $domeinua;
    }
}
