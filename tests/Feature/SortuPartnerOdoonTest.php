<?php

namespace Tests\Feature;

use App\Jobs\SortuPartnerOdoon;
use App\Mail\OngietorriMezua;
use App\Models\Bezeroa;
use App\Services\Odoo\OdooClient;
use App\Services\Odoo\OdooException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// SortuPartnerOdoon Job-a, zuzenean exekutatuta (ilararik gabe): handle() eta failed().
// Eta "Berriz saiatu" ibilbidea.
class SortuPartnerOdoonTest extends TestCase
{
    use RefreshDatabase;

    // Job-a exekutatu, worker-ak egingo lukeen bezala.
    private function exekutatu(Bezeroa $bezeroa): void
    {
        (new SortuPartnerOdoon($bezeroa))->handle(app(OdooClient::class));
    }

    public function test_odoo_k_id_bat_itzultzen_badu_odoo_id_eta_baieztatua_gordetzen_dira(): void
    {
        // Prestatu: Odoo-n ez dago email hori (bilaketa hutsa), eta create-k 42 itzultzen du
        Http::fake([
            'odoo.test/json/2/res.partner/search_read' => Http::response([]),
            'odoo.test/json/2/res.partner/create' => Http::response([42]),
        ]);
        $bezeroa = Bezeroa::factory()->create([
            'izena' => 'Ane',
            'emaila' => 'ane@antzokia.eus',
            'odoo_id' => null,
            'egoera' => Bezeroa::ZAIN,
        ]);

        // Egin
        $this->exekutatu($bezeroa);

        // Egiaztatu: Odoo-ri bidali zaizkion datuak eta lokaleko egoera
        Http::assertSent(function (Request $request) {
            return $request->url() === 'http://odoo.test/json/2/res.partner/create'
                && $request['vals_list'][0]['name'] === 'Ane'
                && $request['vals_list'][0]['email'] === 'ane@antzokia.eus';
        });
        $this->assertDatabaseHas('bezeroak', [
            'id' => $bezeroa->id,
            'odoo_id' => 42,
            'egoera' => Bezeroa::BAIEZTATUA,
        ]);
    }

    public function test_odoo_n_email_hori_badago_ez_da_create_ik_bidaltzen_eta_id_hori_gordetzen_da(): void
    {
        // Prestatu: aurreko saiakera batek sortu zuen (7 id-arekin), baina erantzuna galdu zen
        Http::fake([
            'odoo.test/json/2/res.partner/search_read' => Http::response([['id' => 7]]),
        ]);
        $bezeroa = Bezeroa::factory()->create([
            'emaila' => 'ane@antzokia.eus',
            'odoo_id' => null,
            'egoera' => Bezeroa::ZAIN,
        ]);

        // Egin
        $this->exekutatu($bezeroa);

        // Egiaztatu: email-ez bilatu da, ez da create-rik bidali, eta 7 gorde da
        Http::assertSent(function (Request $request) {
            return $request->url() === 'http://odoo.test/json/2/res.partner/search_read'
                && $request['domain'] === [['email', '=', 'ane@antzokia.eus']];
        });
        Http::assertNotSent(function (Request $request) {
            return str_ends_with($request->url(), '/create');
        });
        $this->assertDatabaseHas('bezeroak', [
            'id' => $bezeroa->id,
            'odoo_id' => 7,
            'egoera' => Bezeroa::BAIEZTATUA,
        ]);
    }

    public function test_odoo_id_badu_jada_ez_zaio_odoo_ri_deitzen(): void
    {
        // Prestatu
        Http::fake();
        $bezeroa = Bezeroa::factory()->create(['odoo_id' => 42]);

        // Egin
        $this->exekutatu($bezeroa);

        // Egiaztatu
        Http::assertNothingSent();
    }

    public function test_odoo_erorita_badago_salbuespena_jaurtitzen_da(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::failedConnection(),
        ]);
        $bezeroa = Bezeroa::factory()->create(['odoo_id' => null, 'egoera' => Bezeroa::ZAIN]);

        // Egiaztatu: Job-ak ez du errorea isilik harrapatzen (ilarak berriro saiatu behar du)
        $this->expectException(OdooException::class);

        // Egin
        $this->exekutatu($bezeroa);
    }

    public function test_failed_ek_bezeroa_huts_egoeran_uzten_du(): void
    {
        // Prestatu
        $bezeroa = Bezeroa::factory()->create(['odoo_id' => null, 'egoera' => Bezeroa::ZAIN]);

        // Egin: ilarak hau egiten du azken saiakerak huts egin ondoren
        (new SortuPartnerOdoon($bezeroa))->failed(new OdooException('Invalid apikey', 401));

        // Egiaztatu
        $this->assertDatabaseHas('bezeroak', [
            'id' => $bezeroa->id,
            'egoera' => Bezeroa::HUTS,
        ]);
    }

    public function test_berriz_saiatu_huts_dagoen_bezeroa_zain_jartzen_du_eta_job_a_bidaltzen_du(): void
    {
        // Prestatu
        Queue::fake();
        $bezeroa = Bezeroa::factory()->create(['odoo_id' => null, 'egoera' => Bezeroa::HUTS]);

        // Egin
        $erantzuna = $this->post("/bezeroak/{$bezeroa->id}/berriz-saiatu");

        // Egiaztatu
        $this->assertDatabaseHas('bezeroak', ['id' => $bezeroa->id, 'egoera' => Bezeroa::ZAIN]);
        Queue::assertPushed(SortuPartnerOdoon::class, function (SortuPartnerOdoon $job) use ($bezeroa) {
            return $job->bezeroa->id === $bezeroa->id;
        });
        $erantzuna->assertRedirect(route('bezeroak.index'));
    }

    public function test_berriz_saiatu_baieztatua_dagoen_bezeroarekin_ez_du_ezer_bidaltzen(): void
    {
        // Prestatu
        Queue::fake();
        $bezeroa = Bezeroa::factory()->create(['odoo_id' => 42, 'egoera' => Bezeroa::BAIEZTATUA]);

        // Egin
        $erantzuna = $this->post("/bezeroak/{$bezeroa->id}/berriz-saiatu");

        // Egiaztatu: egoera ez da aldatu eta ez da Job-ik bidali
        Queue::assertNothingPushed();
        $this->assertDatabaseHas('bezeroak', ['id' => $bezeroa->id, 'egoera' => Bezeroa::BAIEZTATUA]);
        $erantzuna->assertSessionHas('errorea');
    }

    public function test_odoo_k_baietz_esaten_badu_ongietorri_emaila_ilaran_uzten_da(): void
    {
        // Prestatu
        Mail::fake();
        Http::fake([
            'odoo.test/json/2/res.partner/search_read' => Http::response([]),
            'odoo.test/json/2/res.partner/create' => Http::response([42]),
        ]);
        $bezeroa = Bezeroa::factory()->create([
            'emaila' => 'ane@antzokia.eus',
            'odoo_id' => null,
            'egoera' => Bezeroa::ZAIN,
        ]);

        // Egin
        $this->exekutatu($bezeroa);

        // Egiaztatu: ilaran (ShouldQueue), bezeroari zuzenduta
        Mail::assertQueued(OngietorriMezua::class, function (OngietorriMezua $mezua) {
            return $mezua->hasTo('ane@antzokia.eus');
        });
    }

    public function test_odoo_k_huts_egiten_badu_ez_da_emailik_bidaltzen(): void
    {
        // Prestatu
        Mail::fake();
        Http::fake([
            'odoo.test/*' => Http::failedConnection(),
        ]);
        $bezeroa = Bezeroa::factory()->create(['odoo_id' => null, 'egoera' => Bezeroa::ZAIN]);

        // Egin: Job-ak huts egiten du (salbuespena)
        try {
            $this->exekutatu($bezeroa);
        } catch (OdooException $e) {
            // espero zen
        }

        // Egiaztatu
        Mail::assertNothingQueued();
        Mail::assertNothingSent();
    }
}

