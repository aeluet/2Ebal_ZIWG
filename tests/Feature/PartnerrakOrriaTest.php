<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// GET /partnerrak orriaren testak: Odoo-k erantzun duenean eta Odoo-k huts egin duenean.
class PartnerrakOrriaTest extends TestCase
{
    public function test_partnerrak_orriak_odoo_ko_partnerren_izenak_erakusten_ditu(): void
    {
        // Prestatu: Odoo faltsuak bi partner itzuliko ditu
        Http::fake([
            'odoo.test/*' => Http::response([
                ['id' => 1, 'name' => 'Ane', 'email' => 'ane@antzokia.eus', 'phone' => false],
                ['id' => 2, 'name' => 'Iker', 'email' => 'iker@antzokia.eus', 'phone' => '943000111'],
            ]),
        ]);

        // Egin
        $erantzuna = $this->get('/partnerrak');

        // Egiaztatu
        $erantzuna->assertStatus(200);
        $erantzuna->assertSee('Ane');
        $erantzuna->assertSee('Iker');
        $erantzuna->assertDontSee('Ezin izan dira partner-ak Odoo-tik kargatu');
    }

    public function test_odoo_erorita_badago_orriak_mezu_atsegina_erakusten_du(): void
    {
        // Prestatu: konexiorik ez
        Http::fake([
            'odoo.test/*' => Http::failedConnection(),
        ]);

        // Egin
        $erantzuna = $this->get('/partnerrak');

        // Egiaztatu: 200 (ez 500!) eta mezu atsegina
        $erantzuna->assertStatus(200);
        $erantzuna->assertSee('Ezin izan dira partner-ak Odoo-tik kargatu');
    }

    public function test_gaki_okerra_bada_orriak_mezu_atsegina_erakusten_du(): void
    {
        // Prestatu: Odoo-k 401 erantzungo du
        Http::fake([
            'odoo.test/*' => Http::response(['message' => 'Invalid apikey'], 401),
        ]);

        // Egin
        $erantzuna = $this->get('/partnerrak');

        // Egiaztatu
        $erantzuna->assertStatus(200);
        $erantzuna->assertSee('Ezin izan dira partner-ak Odoo-tik kargatu');
        $erantzuna->assertDontSee('Invalid apikey');
    }

    public function test_odoo_k_partnerrik_ez_badu_ez_dago_partner_ik_erakusten_du(): void
    {
        // Prestatu: zerrenda hutsa
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        $erantzuna = $this->get('/partnerrak');

        // Egiaztatu
        $erantzuna->assertStatus(200);
        $erantzuna->assertSee('Ez dago partner-ik');
    }
}
