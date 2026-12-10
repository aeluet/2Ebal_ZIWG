<?php

namespace Tests\Feature;

use App\Models\Bezeroa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// GET /bezeroak: bezero lokalen zerrenda. Odoo-ri ez zaio deitzen.
class BezeroakZerrendaTest extends TestCase
{
    use RefreshDatabase;

    public function test_zerrendak_bezeroak_eta_beren_egoera_erakusten_ditu(): void
    {
        // Prestatu
        Bezeroa::factory()->create(['izena' => 'Ane', 'egoera' => Bezeroa::ZAIN, 'odoo_id' => null]);
        Bezeroa::factory()->create(['izena' => 'Iker', 'egoera' => Bezeroa::BAIEZTATUA, 'odoo_id' => 42]);

        // Egin
        $erantzuna = $this->get('/bezeroak');

        // Egiaztatu
        $erantzuna->assertStatus(200);
        $erantzuna->assertSee('Ane');
        $erantzuna->assertSee('Iker');
        $erantzuna->assertSee('egoera-zain');
        $erantzuna->assertSee('egoera-baieztatua');
        $erantzuna->assertSee('42');
    }

    public function test_berriz_saiatu_botoia_huts_egoeran_dauden_bezeroetan_bakarrik_agertzen_da(): void
    {
        // Prestatu
        Bezeroa::factory()->create(['egoera' => Bezeroa::BAIEZTATUA]);
        $hutsa = Bezeroa::factory()->create(['egoera' => Bezeroa::HUTS, 'odoo_id' => null]);

        // Egin
        $erantzuna = $this->get('/bezeroak');

        // Egiaztatu: botoi bakarra, huts dagoen bezeroarena
        $erantzuna->assertSee(route('bezeroak.berriz-saiatu', $hutsa));
        $this->assertSame(1, substr_count($erantzuna->getContent(), 'Berriz saiatu'));
    }
}
