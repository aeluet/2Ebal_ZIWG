<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// Zuk zeuk S6 (TDD): /produktuak?gehienez=50 → Odoo-ri [['list_price', '<=', 50]] domeinua.
class ProduktuakIragaziTest extends TestCase
{
    public function test_gehienez_prezioarekin_prezioaren_iragazkia_bidaltzen_dio_odoo_ri(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        $this->get('/produktuak?gehienez=50');

        // Egiaztatu: prezioa zenbaki gisa (50.0), ez testu gisa ('50')
        [$eskaera] = Http::recorded()->first();
        $this->assertSame([['list_price', '<=', 50.0]], $eskaera['domain']);
    }

    public function test_gehienez_gabe_domeinu_hutsa_bidaltzen_dio_odoo_ri(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        $this->get('/produktuak');

        // Egiaztatu: iragazkirik gabe, orain arte bezala
        [$eskaera] = Http::recorded()->first();
        $this->assertSame([], $eskaera['domain']);
    }

    public function test_gehienez_ez_numerikoarekin_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen(): void
    {
        // Prestatu
        Http::fake();

        // Egin
        $erantzuna = $this->get('/produktuak?gehienez=merkea');

        // Egiaztatu: balidazio-errorea, eta Odoo-ri ez zaio ezer bidali
        $erantzuna->assertSessionHasErrors('gehienez');
        Http::assertNothingSent();
    }

    public function test_gehienez_negatiboarekin_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen(): void
    {
        // Prestatu
        Http::fake();

        // Egin
        $erantzuna = $this->get('/produktuak?gehienez=-5');

        // Egiaztatu: -5 zenbakia da, baina prezio negatiborik ez dago
        $erantzuna->assertSessionHasErrors('gehienez');
        Http::assertNothingSent();
    }

    public function test_bilatu_eta_gehienez_batera_bi_iragazkiak_bidaltzen_dizkio_odoo_ri(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        $this->get('/produktuak?bilatu=sarrera&gehienez=50');

        // Egiaztatu: bi baldintzak (Odoo-k AND gisa elkartzen ditu)
        [$eskaera] = Http::recorded()->first();
        $this->assertSame([
            ['name', 'ilike', 'sarrera'],
            ['list_price', '<=', 50.0],
        ], $eskaera['domain']);
    }

    public function test_iragazki_inputek_idatzitako_balioak_mantentzen_dituzte(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        $erantzuna = $this->get('/produktuak?bilatu=sarrera&gehienez=50');

        // Egiaztatu: formularioa orrian, eta inputetan idatzitakoa (false: HTMLa ihes egin gabe bilatu)
        $erantzuna->assertSee('name="bilatu"', false);
        $erantzuna->assertSee('value="sarrera"', false);
        $erantzuna->assertSee('name="gehienez"', false);
        $erantzuna->assertSee('value="50"', false);
    }

    public function test_gehienez_okerraren_errore_mezua_produktuen_orrian_erakusten_da(): void
    {
        // Prestatu: birbideratu ondoren orriak Odoo-ri deituko dio (iragazkirik gabe)
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin: produktuen orritik bidali, eta birbideraketari jarraitu
        $erantzuna = $this->from(route('produktuak.index'))
            ->followingRedirects()
            ->get('/produktuak?gehienez=-5');

        // Egiaztatu: gure mezua orrian
        $erantzuna->assertStatus(200);
        $erantzuna->assertSee('Gehienezko prezioa ezin da negatiboa izan.');
    }
}
