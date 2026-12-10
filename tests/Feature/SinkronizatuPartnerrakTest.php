<?php

namespace Tests\Feature;

use App\Models\Bezeroa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// odoo:sinkronizatu-partnerrak komandoa: $this->artisan(...) komandoa exekutatzen du testean.
class SinkronizatuPartnerrakTest extends TestCase
{
    use RefreshDatabase;

    public function test_odoo_ko_partner_berria_bezero_berria_da(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([
                ['id' => 7, 'name' => 'Ane', 'email' => 'ane@antzokia.eus', 'phone' => false],
            ]),
        ]);

        // Egin + Egiaztatu (irteera eta irteera-kodea)
        $this->artisan('odoo:sinkronizatu-partnerrak')
            ->expectsOutput('1 sortuta, 0 eguneratuta, 0 saltatuta.')
            ->assertSuccessful();

        // Egiaztatu: DB-an, baieztatua eta telefonoa null (Odoo-ren false)
        $this->assertDatabaseHas('bezeroak', [
            'odoo_id' => 7,
            'izena' => 'Ane',
            'emaila' => 'ane@antzokia.eus',
            'telefonoa' => null,
            'egoera' => Bezeroa::BAIEZTATUA,
        ]);
    }

    public function test_odoo_n_izena_aldatuta_lokalean_eguneratzen_da(): void
    {
        // Prestatu: lokalean "Ane", Odoo-n "Ane Etxeberria"
        Bezeroa::factory()->create(['odoo_id' => 7, 'izena' => 'Ane', 'emaila' => 'ane@antzokia.eus']);
        Http::fake([
            'odoo.test/*' => Http::response([
                ['id' => 7, 'name' => 'Ane Etxeberria', 'email' => 'ane@antzokia.eus', 'phone' => '943000111'],
            ]),
        ]);

        // Egin
        $this->artisan('odoo:sinkronizatu-partnerrak')
            ->expectsOutput('0 sortuta, 1 eguneratuta, 0 saltatuta.')
            ->assertSuccessful();

        // Egiaztatu: Odoo da nagusia
        $this->assertDatabaseCount('bezeroak', 1);
        $this->assertDatabaseHas('bezeroak', [
            'odoo_id' => 7,
            'izena' => 'Ane Etxeberria',
            'telefonoa' => '943000111',
        ]);
    }

    public function test_email_gatazka_badago_saltatu_egiten_da_eta_beste_bezeroa_ez_da_ukitzen(): void
    {
        // Prestatu: lokalean ane@ beste odoo_id batekin (7). Odoo-k 8 dakar email berarekin.
        Bezeroa::factory()->create(['odoo_id' => 7, 'izena' => 'Ane', 'emaila' => 'ane@antzokia.eus']);
        Http::fake([
            'odoo.test/*' => Http::response([
                ['id' => 8, 'name' => 'Ane Bikoiztua', 'email' => 'ane@antzokia.eus', 'phone' => false],
                ['id' => 9, 'name' => 'Iker', 'email' => 'iker@antzokia.eus', 'phone' => false],
            ]),
        ]);

        // Egin: ez da erortzen, eta hurrengo partner-arekin jarraitzen du
        $this->artisan('odoo:sinkronizatu-partnerrak')
            ->expectsOutputToContain('Saltatuta: ane@antzokia.eus')
            ->expectsOutput('1 sortuta, 0 eguneratuta, 1 saltatuta.')
            ->assertSuccessful();

        // Egiaztatu: Ane bere horretan, Iker sortuta, 8 ez dago
        $this->assertDatabaseHas('bezeroak', ['odoo_id' => 7, 'izena' => 'Ane']);
        $this->assertDatabaseHas('bezeroak', ['odoo_id' => 9, 'izena' => 'Iker']);
        $this->assertDatabaseMissing('bezeroak', ['odoo_id' => 8]);
    }

    public function test_odoo_erorita_badago_komandoak_huts_egiten_du_eta_db_a_ez_da_ukitzen(): void
    {
        // Prestatu
        $ane = Bezeroa::factory()->create(['odoo_id' => 7, 'izena' => 'Ane']);
        Http::fake([
            'odoo.test/*' => Http::failedConnection(),
        ]);

        // Egin
        $this->artisan('odoo:sinkronizatu-partnerrak')
            ->expectsOutputToContain('Ezin izan da Odoo-rekin sinkronizatu')
            ->assertFailed();

        // Egiaztatu
        $this->assertDatabaseCount('bezeroak', 1);
        $this->assertDatabaseHas('bezeroak', ['id' => $ane->id, 'izena' => 'Ane']);
    }
}
