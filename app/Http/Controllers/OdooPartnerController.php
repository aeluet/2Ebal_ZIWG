<?php

namespace App\Http\Controllers;

use App\Services\Odoo\OdooClient;
use App\Services\Odoo\OdooException;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OdooPartnerController extends Controller
{
    // GET /partnerrak: Odoo-ko partner-en zerrenda.
    public function index(Request $request, OdooClient $odoo): View
    {
        $bilatu = $request->query('bilatu');
        $domeinua = $this->bilaketaDomeinua($bilatu);

        try {
            $partnerrak = $odoo->searchRead('res.partner', $domeinua, ['name', 'email', 'phone']);
        } catch (OdooException $e) {
            report($e); // logean gorde, xehetasunak ikusi ahal izateko

            return view('partnerrak.index', [
                'partnerrak' => [],
                'bilatu' => $bilatu,
                'errorea' => 'Ezin izan dira partner-ak Odoo-tik kargatu. Saiatu berriro geroago.',
            ]);
        }

        return view('partnerrak.index', [
            'partnerrak' => $partnerrak,
            'bilatu' => $bilatu,
        ]);
    }

    // Bilaketa-testutik Odoo-ren domeinua eraiki.
    // 'ilike': izenean testua duten partner-ak, maiuskulak/minuskulak berdin. Testurik ez → partner guztiak.
    private function bilaketaDomeinua(?string $bilatu): array
    {
        if (filled($bilatu)) {
            return [['name', 'ilike', $bilatu]];
        }

        return [];
    }
}
