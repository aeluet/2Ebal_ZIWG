<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// TDD: /partnerrak?bilatu=acme → Odoo-ri [['name', 'ilike', 'acme']] domeinua.
class PartnerrakBilatuTest extends TestCase
{
    public function test_bilatu_testuarekin_izenaren_iragazkia_bidaltzen_dio_odoo_ri(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        $this->get('/partnerrak?bilatu=acme');

        // Egiaztatu: Odoo-ri bidalitako domeinua
        [$eskaera] = Http::recorded()->first();
        $this->assertSame([['name', 'ilike', 'acme']], $eskaera['domain']);
    }

    public function test_bilatu_gabe_domeinu_hutsa_bidaltzen_dio_odoo_ri(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        $this->get('/partnerrak');

        // Egiaztatu: iragazkirik gabe, orain arte bezala
        [$eskaera] = Http::recorded()->first();
        $this->assertSame([], $eskaera['domain']);
    }

    public function test_bilatu_hutsik_domeinu_hutsa_bidaltzen_dio_odoo_ri(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin: formularioa ezer idatzi gabe bidalita
        $this->get('/partnerrak?bilatu=');

        // Egiaztatu: bilatu gabe bezala
        [$eskaera] = Http::recorded()->first();
        $this->assertSame([], $eskaera['domain']);
    }

    public function test_bilaketa_inputak_idatzitako_testua_mantentzen_du(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        $erantzuna = $this->get('/partnerrak?bilatu=acme');

        // Egiaztatu: formularioa orrian, eta inputean "acme" (false: HTMLa ihes egin gabe bilatu)
        $erantzuna->assertSee('name="bilatu"', false);
        $erantzuna->assertSee('value="acme"', false);
    }
}
