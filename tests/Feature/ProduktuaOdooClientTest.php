<?php

namespace Tests\Feature;

use App\Services\Odoo\OdooClient;
use App\Services\Odoo\OdooException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// Zuk zeuk S4: OdooClient-en testak, oraingoan product.product-ekin.
// Odoo-ren balio faltsuak phpunit.xml-n: url http://odoo.test, db proba, gakoa gako-faltsua.
class ProduktuaOdooClientTest extends TestCase
{
    public function test_search_read_ek_odoo_k_itzultzen_dituen_produktuak_itzultzen_ditu(): void
    {
        // Prestatu: Odoo faltsuak bi produktu itzuliko ditu
        Http::fake([
            'odoo.test/*' => Http::response([
                ['id' => 1, 'name' => 'Sarrera orokorra', 'default_code' => 'SAR-01', 'list_price' => 12.5],
                ['id' => 2, 'name' => 'Abonua', 'default_code' => false, 'list_price' => 80.5],
            ]),
        ]);

        // Egin
        $produktuak = app(OdooClient::class)->searchRead('product.product', [], ['name', 'default_code', 'list_price']);

        // Egiaztatu
        $this->assertCount(2, $produktuak);
        $this->assertSame('Sarrera orokorra', $produktuak[0]['name']);
        $this->assertSame(80.5, $produktuak[1]['list_price']);
    }

    public function test_search_read_ek_helbide_goiburu_eta_gorputz_zuzenak_bidaltzen_ditu(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        app(OdooClient::class)->searchRead('product.product', [['sale_ok', '=', true]], ['name', 'list_price']);

        // Egiaztatu: zer bidali dio gure kodeak Odoo faltsuari?
        Http::assertSent(function (Request $request) {
            return $request->url() === 'http://odoo.test/json/2/product.product/search_read'
                && $request->hasHeader('Authorization', 'Bearer gako-faltsua')
                && $request->hasHeader('X-Odoo-Database', 'proba')
                && $request['domain'] === [['sale_ok', '=', true]]
                && $request['fields'] === ['name', 'list_price'];
        });
    }

    public function test_create_ek_produktuaren_vals_list_bidaltzen_du_eta_lehen_id_a_itzultzen_du(): void
    {
        // Prestatu: Odoo-ren create-ek id-en zerrenda itzultzen du
        Http::fake([
            'odoo.test/*' => Http::response([7]),
        ]);

        // Egin
        $id = app(OdooClient::class)->create('product.product', [
            'name' => 'Sarrera orokorra',
            'default_code' => 'SAR-01',
            'list_price' => 12.5,
        ]);

        // Egiaztatu
        $this->assertSame(7, $id);
        Http::assertSent(function (Request $request) {
            return $request->url() === 'http://odoo.test/json/2/product.product/create'
                && $request['vals_list'] === [[
                    'name' => 'Sarrera orokorra',
                    'default_code' => 'SAR-01',
                    'list_price' => 12.5,
                ]];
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
            app(OdooClient::class)->searchRead('product.product', [], ['name']);
            $this->fail('OdooException bat espero zen.');
        } catch (OdooException $e) {
            $salbuespena = $e;
        }

        // Egiaztatu
        $this->assertSame(401, $salbuespena->egoera);
        $this->assertSame('Invalid apikey', $salbuespena->getMessage());
    }
}
