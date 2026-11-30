<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// Zuk zeuk S5: GET /produktuak orriaren testak, Odoo-k erantzun duenean eta huts egin duenean.
class ProduktuakOrriaTest extends TestCase
{
    public function test_produktuak_orriak_odoo_ko_produktuak_erakusten_ditu(): void
    {
        // Prestatu: Odoo faltsuak bi produktu itzuliko ditu
        Http::fake([
            'odoo.test/*' => Http::response([
                ['id' => 1, 'name' => 'Sarrera orokorra', 'default_code' => 'SAR-01', 'list_price' => 12.5],
                ['id' => 2, 'name' => 'Abonua', 'default_code' => false, 'list_price' => 80.0],
            ]),
        ]);

        // Egin
        $erantzuna = $this->get('/produktuak');

        // Egiaztatu: izenak, erreferentzia eta prezioa formatuarekin
        $erantzuna->assertStatus(200);
        $erantzuna->assertSee('Sarrera orokorra');
        $erantzuna->assertSee('SAR-01');
        $erantzuna->assertSee('12,50 €');
        $erantzuna->assertSee('Abonua');
        $erantzuna->assertDontSee('Ezin izan dira produktuak Odoo-tik kargatu');
    }

    public function test_odoo_erorita_badago_orriak_mezu_atsegina_erakusten_du(): void
    {
        // Prestatu: konexiorik ez
        Http::fake([
            'odoo.test/*' => Http::failedConnection(),
        ]);

        // Egin
        $erantzuna = $this->get('/produktuak');

        // Egiaztatu: 200 (ez 500!) eta mezu atsegina
        $erantzuna->assertStatus(200);
        $erantzuna->assertSee('Ezin izan dira produktuak Odoo-tik kargatu');
    }

    public function test_gaki_okerra_bada_orriak_mezu_atsegina_erakusten_du(): void
    {
        // Prestatu: Odoo-k 401 erantzungo du
        Http::fake([
            'odoo.test/*' => Http::response(['message' => 'Invalid apikey'], 401),
        ]);

        // Egin
        $erantzuna = $this->get('/produktuak');

        // Egiaztatu
        $erantzuna->assertStatus(200);
        $erantzuna->assertSee('Ezin izan dira produktuak Odoo-tik kargatu');
        $erantzuna->assertDontSee('Invalid apikey');
    }

    public function test_odoo_k_produkturik_ez_badu_ez_dago_produkturik_erakusten_du(): void
    {
        // Prestatu: zerrenda hutsa
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        $erantzuna = $this->get('/produktuak');

        // Egiaztatu
        $erantzuna->assertStatus(200);
        $erantzuna->assertSee('Ez dago produkturik');
    }
}
