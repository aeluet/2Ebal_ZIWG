<?php

namespace Tests\Feature;

use App\Services\Odoo\OdooClient;
use App\Services\Odoo\OdooException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// Feature-n dago, Laravel-en edukiontzia (config, Http fasadea...) behar duelako.
// Odoo-ren balio faltsuak phpunit.xml-n: url http://odoo.test, db proba, gakoa gako-faltsua.
class OdooClientTest extends TestCase
{
    public function test_search_read_ek_odoo_k_itzultzen_dituen_partnerrak_itzultzen_ditu(): void
    {
        // Prestatu: Odoo faltsuak bi partner itzuliko ditu
        Http::fake([
            'odoo.test/*' => Http::response([
                ['id' => 1, 'name' => 'Ane', 'email' => 'ane@antzokia.eus', 'phone' => false],
                ['id' => 2, 'name' => 'Iker', 'email' => 'iker@antzokia.eus', 'phone' => '943000111'],
            ]),
        ]);

        // Egin
        $partnerrak = app(OdooClient::class)->searchRead('res.partner', [], ['name', 'email', 'phone']);

        // Egiaztatu
        $this->assertCount(2, $partnerrak);
        $this->assertSame('Ane', $partnerrak[0]['name']);
        $this->assertSame('Iker', $partnerrak[1]['name']);
    }

    public function test_search_read_ek_helbide_goiburu_eta_gorputz_zuzenak_bidaltzen_ditu(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        app(OdooClient::class)->searchRead('res.partner', [['is_company', '=', true]], ['name', 'email']);

        // Egiaztatu: zer bidali dio gure kodeak Odoo faltsuari?
        Http::assertSent(function (Request $request) {
            return $request->url() === 'http://odoo.test/json/2/res.partner/search_read'
                && $request->hasHeader('Authorization', 'Bearer gako-faltsua')
                && $request->hasHeader('X-Odoo-Database', 'proba')
                && $request['domain'] === [['is_company', '=', true]]
                && $request['fields'] === ['name', 'email'];
        });
    }

    public function test_401_erantzunak_odoo_exception_jaurtitzen_du_egoera_eta_mezuarekin(): void
    {
        // Prestatu: Odoo faltsuak gaki okerra dela erantzungo du
        Http::fake([
            'odoo.test/*' => Http::response([
                'name' => 'werkzeug.exceptions.Unauthorized',
                'message' => 'Invalid apikey',
            ], 401),
        ]);

        // Egin
        try {
            app(OdooClient::class)->searchRead('res.partner', [], ['name']);
            $this->fail('OdooException bat espero zen.');
        } catch (OdooException $e) {
            $salbuespena = $e;
        }

        // Egiaztatu
        $this->assertSame(401, $salbuespena->egoera);
        $this->assertSame('Invalid apikey', $salbuespena->getMessage());
    }

    public function test_konexio_erroreak_odoo_exception_jaurtitzen_du_0_egoerarekin(): void
    {
        // Prestatu: Odoo ez dago (konexiorik ez)
        Http::fake([
            'odoo.test/*' => Http::failedConnection(),
        ]);

        // Egin
        try {
            app(OdooClient::class)->searchRead('res.partner', [], ['name']);
            $this->fail('OdooException bat espero zen.');
        } catch (OdooException $e) {
            $salbuespena = $e;
        }

        // Egiaztatu
        $this->assertSame(0, $salbuespena->egoera);
        $this->assertStringContainsString('Ezin da Odoo-rekin konektatu', $salbuespena->getMessage());
    }

    public function test_create_ek_vals_list_bidaltzen_du_eta_lehen_id_a_itzultzen_du(): void
    {
        // Prestatu: Odoo-ren create-ek id-en zerrenda itzultzen du
        Http::fake([
            'odoo.test/*' => Http::response([42]),
        ]);

        // Egin
        $id = app(OdooClient::class)->create('res.partner', ['name' => 'Ane', 'email' => 'ane@antzokia.eus']);

        // Egiaztatu
        $this->assertSame(42, $id);
        Http::assertSent(function (Request $request) {
            return $request->url() === 'http://odoo.test/json/2/res.partner/create'
                && $request['vals_list'] === [['name' => 'Ane', 'email' => 'ane@antzokia.eus']];
        });
    }
}
