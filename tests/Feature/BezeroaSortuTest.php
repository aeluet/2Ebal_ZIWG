<?php

namespace Tests\Feature;

use App\Models\Bezeroa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// POST /bezeroak: bide ona eta bide txarrak.
// CSRF tokena ez da behar: Laravel-ek automatikoki desaktibatzen du testetan.
class BezeroaSortuTest extends TestCase
{
    use RefreshDatabase;

    public function test_datu_onekin_bezeroa_odoo_n_eta_lokalean_sortzen_da(): void
    {
        // Prestatu: Odoo-k 42 id-a itzuliko du
        Http::fake([
            'odoo.test/*' => Http::response([42]),
        ]);

        // Egin
        $erantzuna = $this->post('/bezeroak', [
            'izena' => 'Ane',
            'emaila' => 'ane@antzokia.eus',
            'telefonoa' => '943000111',
        ]);

        // Egiaztatu: Odoo-ri bidali zaio?
        Http::assertSent(function (Request $request) {
            return $request->url() === 'http://odoo.test/json/2/res.partner/create'
                && $request['vals_list'][0]['name'] === 'Ane'
                && $request['vals_list'][0]['email'] === 'ane@antzokia.eus';
        });

        // Egiaztatu: guk gorde dugu, odoo_id-arekin?
        $this->assertDatabaseHas('bezeroak', [
            'izena' => 'Ane',
            'emaila' => 'ane@antzokia.eus',
            'telefonoa' => '943000111',
            'odoo_id' => 42,
        ]);

        // Egiaztatu: birbideratu, mezu berdearekin?
        $erantzuna->assertRedirect(route('partnerrak.index'));
        $erantzuna->assertSessionHas('arrakasta');
    }

    public function test_telefonorik_gabe_odoo_ri_false_bidaltzen_zaio_eta_lokalean_null(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([43]),
        ]);

        // Egin
        $this->post('/bezeroak', [
            'izena' => 'Iker',
            'emaila' => 'iker@antzokia.eus',
            'telefonoa' => '',
        ]);

        // Egiaztatu: Odoo-n "hutsa" false da; lokalean null
        Http::assertSent(function (Request $request) {
            return $request['vals_list'][0]['phone'] === false;
        });
        $this->assertDatabaseHas('bezeroak', [
            'emaila' => 'iker@antzokia.eus',
            'telefonoa' => null,
            'odoo_id' => 43,
        ]);
    }

    public function test_izenik_gabe_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen(): void
    {
        // Prestatu
        Http::fake();

        // Egin
        $erantzuna = $this->post('/bezeroak', [
            'izena' => '',
            'emaila' => 'ane@antzokia.eus',
        ]);

        // Egiaztatu
        $erantzuna->assertSessionHasErrors('izena');
        Http::assertNothingSent();
        $this->assertDatabaseCount('bezeroak', 0);
    }

    public function test_email_okerrarekin_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen(): void
    {
        // Prestatu
        Http::fake();

        // Egin
        $erantzuna = $this->post('/bezeroak', [
            'izena' => 'Ane',
            'emaila' => 'ez-da-emaila',
        ]);

        // Egiaztatu
        $erantzuna->assertSessionHasErrors('emaila');
        Http::assertNothingSent();
        $this->assertDatabaseCount('bezeroak', 0);
    }

    public function test_email_bikoiztuarekin_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen(): void
    {
        // Prestatu: email hori duen bezero bat badago jada
        Http::fake();
        Bezeroa::factory()->create(['emaila' => 'ane@antzokia.eus']);

        // Egin
        $erantzuna = $this->post('/bezeroak', [
            'izena' => 'Ane Bikoiztua',
            'emaila' => 'ane@antzokia.eus',
        ]);

        // Egiaztatu: errorea, Odoo-ri ez zaio deitu eta bezero bakarra dago oraindik
        $erantzuna->assertSessionHasErrors('emaila');
        Http::assertNothingSent();
        $this->assertDatabaseCount('bezeroak', 1);
    }

    public function test_odoo_erorita_badago_ez_da_bezerorik_gordetzen(): void
    {
        // Prestatu: konexiorik ez
        Http::fake([
            'odoo.test/*' => Http::failedConnection(),
        ]);

        // Egin: formularioaren orritik bidali (back()-ek hara itzultzen du)
        $erantzuna = $this->from(route('bezeroak.create'))->post('/bezeroak', [
            'izena' => 'Ane',
            'emaila' => 'ane@antzokia.eus',
        ]);

        // Egiaztatu: ezer ez da gorde, mezu gorria eta datuak mantenduta
        $this->assertDatabaseCount('bezeroak', 0);
        $erantzuna->assertRedirect(route('bezeroak.create'));
        $erantzuna->assertSessionHas('errorea');
        $erantzuna->assertSessionHasInput('izena', 'Ane');
        $erantzuna->assertSessionHasInput('emaila', 'ane@antzokia.eus');
    }
}
