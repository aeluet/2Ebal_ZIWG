<?php

namespace Tests\Feature;

use App\Mail\OngietorriMezua;
use App\Models\Bezeroa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Mailable-a bera: gaia eta edukia (bidali gabe).
class OngietorriMezuaTest extends TestCase
{
    use RefreshDatabase;

    public function test_mezuak_bezeroaren_izena_eta_emaila_ditu(): void
    {
        // Prestatu
        $bezeroa = Bezeroa::factory()->create(['izena' => 'Ane', 'emaila' => 'ane@antzokia.eus']);

        // Egin
        $mezua = new OngietorriMezua($bezeroa);

        // Egiaztatu
        $mezua->assertHasSubject('Ongi etorri Bergarako Antzokira!');
        $mezua->assertSeeInHtml('Kaixo, Ane!');
        $mezua->assertSeeInHtml('ane@antzokia.eus');
    }
}
