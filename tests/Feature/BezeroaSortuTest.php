<?php

namespace Tests\Feature;

use App\Jobs\SortuPartnerOdoon;
use App\Models\Bezeroa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// POST /bezeroak: bide ona eta bide txarrak.
// 3. astetik aurrera kontrolatzaileak ez dio Odoo-ri deitzen: bezeroa gorde eta Job bat ilaran uzten du.
// Queue::fake(): Job-ak ez dira exekutatzen, gorde egiten dira, "bidali al da?" galdetu ahal izateko.
// CSRF tokena ez da behar: Laravel-ek automatikoki desaktibatzen du testetan.
class BezeroaSortuTest extends TestCase
{
    use RefreshDatabase;

    public function test_datu_onekin_bezeroa_zain_gordetzen_da_eta_job_a_ilaran_uzten_da(): void
    {
        // Prestatu
        Queue::fake();
        Http::fake();

        // Egin
        $erantzuna = $this->post('/bezeroak', [
            'izena' => 'Ane',
            'emaila' => 'ane@antzokia.eus',
            'telefonoa' => '943000111',
        ]);

        // Egiaztatu: lokalean gorde da, "zain" egoeran eta odoo_id-rik gabe
        $this->assertDatabaseHas('bezeroak', [
            'izena' => 'Ane',
            'emaila' => 'ane@antzokia.eus',
            'telefonoa' => '943000111',
            'egoera' => Bezeroa::ZAIN,
            'odoo_id' => null,
        ]);

        // Egiaztatu: Job-a ilaran dago, bezero honekin; Odoo-ri ez zaio deitu
        Queue::assertPushed(SortuPartnerOdoon::class, function (SortuPartnerOdoon $job) {
            return $job->bezeroa->emaila === 'ane@antzokia.eus';
        });
        Http::assertNothingSent();

        // Egiaztatu: bezeroen zerrendara birbideratu, mezu berdearekin
        $erantzuna->assertRedirect(route('bezeroak.index'));
        $erantzuna->assertSessionHas('arrakasta', 'Ane bezeroa gorde da. Odoo-ra bidaltzen ari gara.');
    }

    public function test_telefonorik_gabe_lokalean_null_gordetzen_da(): void
    {
        // Prestatu
        Queue::fake();

        // Egin
        $this->post('/bezeroak', [
            'izena' => 'Iker',
            'emaila' => 'iker@antzokia.eus',
            'telefonoa' => '',
        ]);

        // Egiaztatu
        $this->assertDatabaseHas('bezeroak', [
            'emaila' => 'iker@antzokia.eus',
            'telefonoa' => null,
            'egoera' => Bezeroa::ZAIN,
        ]);
    }

    public function test_izenik_gabe_balidazio_errorea_eta_ez_da_job_ik_bidaltzen(): void
    {
        // Prestatu
        Queue::fake();
        Http::fake();

        // Egin
        $erantzuna = $this->post('/bezeroak', [
            'izena' => '',
            'emaila' => 'ane@antzokia.eus',
        ]);

        // Egiaztatu
        $erantzuna->assertSessionHasErrors('izena');
        Queue::assertNothingPushed();
        Http::assertNothingSent();
        $this->assertDatabaseCount('bezeroak', 0);
    }

    public function test_email_okerrarekin_balidazio_errorea_eta_ez_da_job_ik_bidaltzen(): void
    {
        // Prestatu
        Queue::fake();
        Http::fake();

        // Egin
        $erantzuna = $this->post('/bezeroak', [
            'izena' => 'Ane',
            'emaila' => 'ez-da-emaila',
        ]);

        // Egiaztatu
        $erantzuna->assertSessionHasErrors('emaila');
        Queue::assertNothingPushed();
        Http::assertNothingSent();
        $this->assertDatabaseCount('bezeroak', 0);
    }

    public function test_email_bikoiztuarekin_balidazio_errorea_eta_ez_da_job_ik_bidaltzen(): void
    {
        // Prestatu: email hori duen bezero bat badago jada
        Queue::fake();
        Http::fake();
        Bezeroa::factory()->create(['emaila' => 'ane@antzokia.eus']);

        // Egin
        $erantzuna = $this->post('/bezeroak', [
            'izena' => 'Ane Bikoiztua',
            'emaila' => 'ane@antzokia.eus',
        ]);

        // Egiaztatu: errorea, ez da Job-ik bidali eta bezero bakarra dago oraindik
        $erantzuna->assertSessionHasErrors('emaila');
        Queue::assertNothingPushed();
        Http::assertNothingSent();
        $this->assertDatabaseCount('bezeroak', 1);
    }

    public function test_odoo_erorita_badago_ere_bezeroa_zain_gordetzen_da(): void
    {
        // Prestatu: Odoo erorita. Kontrolatzaileak ez dio deitzen, beraz ez dio axola.
        Queue::fake();
        Http::fake([
            'odoo.test/*' => Http::failedConnection(),
        ]);

        // Egin
        $erantzuna = $this->post('/bezeroak', [
            'izena' => 'Ane',
            'emaila' => 'ane@antzokia.eus',
        ]);

        // Egiaztatu: 1. astean ez zen ezer gordetzen; orain bezeroa ez da galtzen
        $this->assertDatabaseHas('bezeroak', [
            'emaila' => 'ane@antzokia.eus',
            'egoera' => Bezeroa::ZAIN,
        ]);
        Queue::assertPushed(SortuPartnerOdoon::class);
        Http::assertNothingSent();
        $erantzuna->assertRedirect(route('bezeroak.index'));
    }
}
