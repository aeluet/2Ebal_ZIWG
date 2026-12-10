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
}
