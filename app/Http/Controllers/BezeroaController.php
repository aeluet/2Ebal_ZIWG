<?php

namespace App\Http\Controllers;

use App\Http\Requests\GordeBezeroaRequest;
use App\Jobs\SortuPartnerOdoon;
use App\Models\Bezeroa;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class BezeroaController extends Controller
{
    // GET /bezeroak: bezero lokalen zerrenda, bakoitza bere egoerarekin.
    public function index(): View
    {
        return view('bezeroak.index', [
            'bezeroak' => Bezeroa::latest()->get(),
        ]);
    }

    // GET /bezeroak/sortu: formularioa.
    public function create(): View
    {
        return view('bezeroak.create');
    }

    // POST /bezeroak: bezeroa orain gorde, Odoo-ra gero bidali (ilaratik).
    public function store(GordeBezeroaRequest $request): RedirectResponse
    {
        // 1. Balidazioa: GordeBezeroaRequest-ek egiten du, metodoa exekutatu aurretik.
        $datuak = $request->validated();

        // 2. Lokalean gorde, "zain" egoeran. Odoo-k ez du zertan piztuta egon.
        $bezeroa = Bezeroa::create([
            'izena' => $datuak['izena'],
            'emaila' => $datuak['emaila'],
            'telefonoa' => $datuak['telefonoa'] ?? null,
            'egoera' => Bezeroa::ZAIN,
        ]);

        // 3. Odoo-ra bidaltzeko lana ilaran utzi. Worker-ak egingo du.
        SortuPartnerOdoon::dispatch($bezeroa);

        // 4. Berehala erantzun.
        return redirect()
            ->route('bezeroak.index')
            ->with('arrakasta', "{$bezeroa->izena} bezeroa gorde da. Odoo-ra bidaltzen ari gara.");
    }

    // POST /bezeroak/{bezeroa}/berriz-saiatu: "huts" egoeran dagoen bezeroa berriro ilarara.
    // Kontuz: ekoizpenean admin-entzat bakarrik izan beharko luke (autentifikazioa, 4. astetik aurrera).
    public function berrizSaiatu(Bezeroa $bezeroa): RedirectResponse
    {
        if ($bezeroa->egoera !== Bezeroa::HUTS) {
            return back()->with('errorea', "{$bezeroa->izena} bezeroa ez dago huts egoeran.");
        }

        $bezeroa->update(['egoera' => Bezeroa::ZAIN]);
        SortuPartnerOdoon::dispatch($bezeroa);

        return redirect()
            ->route('bezeroak.index')
            ->with('arrakasta', "{$bezeroa->izena} bezeroa berriro bidaltzen ari gara Odoo-ra.");
    }
}
