<?php

namespace Tests\Feature;

use App\Models\Produktua;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// Zuk zeuk S5: POST /produktuak, bide ona eta bide txarrak.
class ProduktuaSortuTest extends TestCase
{
    use RefreshDatabase;

    public function test_datu_onekin_produktua_odoo_n_eta_lokalean_sortzen_da(): void
    {
        // Prestatu: Odoo-k 7 id-a itzuliko du
        Http::fake([
            'odoo.test/*' => Http::response([7]),
        ]);

        // Egin
        $erantzuna = $this->post('/produktuak', [
            'izena' => 'Sarrera orokorra',
            'erreferentzia' => 'SAR-01',
            'prezioa' => '12.50',
        ]);

        // Egiaztatu: Odoo-ri bidali zaio? (prezioa zenbaki gisa, ez testu gisa)
        Http::assertSent(function (Request $request) {
            return $request->url() === 'http://odoo.test/json/2/product.product/create'
                && $request['vals_list'][0]['name'] === 'Sarrera orokorra'
                && $request['vals_list'][0]['default_code'] === 'SAR-01'
                && $request['vals_list'][0]['list_price'] === 12.5;
        });

        // Egiaztatu: guk gorde dugu, odoo_id-arekin?
        $this->assertDatabaseHas('produktuak', [
            'izena' => 'Sarrera orokorra',
            'erreferentzia' => 'SAR-01',
            'prezioa' => 12.5,
            'odoo_id' => 7,
        ]);

        // Egiaztatu: birbideratu, mezu berdearekin?
        $erantzuna->assertRedirect(route('produktuak.index'));
        $erantzuna->assertSessionHas('arrakasta');
    }

    public function test_izenik_gabe_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen(): void
    {
        // Prestatu
        Http::fake();

        // Egin
        $erantzuna = $this->post('/produktuak', [
            'izena' => '',
            'erreferentzia' => 'SAR-01',
            'prezioa' => '12.50',
        ]);

        // Egiaztatu
        $erantzuna->assertSessionHasErrors('izena');
        Http::assertNothingSent();
        $this->assertDatabaseCount('produktuak', 0);
    }

    public function test_prezio_negatiboarekin_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen(): void
    {
        // Prestatu
        Http::fake();

        // Egin
        $erantzuna = $this->post('/produktuak', [
            'izena' => 'Sarrera orokorra',
            'erreferentzia' => 'SAR-01',
            'prezioa' => '-5',
        ]);

        // Egiaztatu: errore-mezua gurea da (messages())
        $erantzuna->assertSessionHasErrors(['prezioa' => 'Prezioa ezin da negatiboa izan.']);
        Http::assertNothingSent();
        $this->assertDatabaseCount('produktuak', 0);
    }

    public function test_prezio_ez_numerikoarekin_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen(): void
    {
        // Prestatu
        Http::fake();

        // Egin
        $erantzuna = $this->post('/produktuak', [
            'izena' => 'Sarrera orokorra',
            'erreferentzia' => 'SAR-01',
            'prezioa' => 'doan',
        ]);

        // Egiaztatu
        $erantzuna->assertSessionHasErrors('prezioa');
        Http::assertNothingSent();
        $this->assertDatabaseCount('produktuak', 0);
    }

    public function test_erreferentzia_bikoiztuarekin_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen(): void
    {
        // Prestatu: erreferentzia hori duen produktu bat badago jada
        Http::fake();
        Produktua::factory()->create(['erreferentzia' => 'SAR-01']);

        // Egin
        $erantzuna = $this->post('/produktuak', [
            'izena' => 'Sarrera bikoiztua',
            'erreferentzia' => 'SAR-01',
            'prezioa' => '10',
        ]);

        // Egiaztatu: errorea, Odoo-ri ez zaio deitu eta produktu bakarra dago oraindik
        $erantzuna->assertSessionHasErrors('erreferentzia');
        Http::assertNothingSent();
        $this->assertDatabaseCount('produktuak', 1);
    }

    public function test_odoo_erorita_badago_ez_da_produkturik_gordetzen(): void
    {
        // Prestatu: konexiorik ez
        Http::fake([
            'odoo.test/*' => Http::failedConnection(),
        ]);

        // Egin: formularioaren orritik bidali (back()-ek hara itzultzen du)
        $erantzuna = $this->from(route('produktuak.create'))->post('/produktuak', [
            'izena' => 'Sarrera orokorra',
            'erreferentzia' => 'SAR-01',
            'prezioa' => '12.50',
        ]);

        // Egiaztatu: ezer ez da gorde, mezu gorria eta datuak mantenduta
        $this->assertDatabaseCount('produktuak', 0);
        $erantzuna->assertRedirect(route('produktuak.create'));
        $erantzuna->assertSessionHas('errorea');
        $erantzuna->assertSessionHasInput('izena', 'Sarrera orokorra');
        $erantzuna->assertSessionHasInput('prezioa', '12.50');
    }
}
