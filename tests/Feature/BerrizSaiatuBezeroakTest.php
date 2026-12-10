<?php

namespace Tests\Feature;

use App\Jobs\SortuPartnerOdoon;
use App\Models\Bezeroa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// bezeroak:berriz-saiatu komandoa: ordubete baino gehiago huts daramatenak bakarrik.
class BerrizSaiatuBezeroakTest extends TestCase
{
    use RefreshDatabase;

    public function test_huts_zaharrak_berriro_bidaltzen_ditu_eta_besteak_ez(): void
    {
        // Prestatu: hiru bezero
        Queue::fake();
        $hutsZaharra = Bezeroa::factory()->create([
            'egoera' => Bezeroa::HUTS, 'odoo_id' => null, 'updated_at' => now()->subHours(2),
        ]);
        $hutsBerria = Bezeroa::factory()->create([
            'egoera' => Bezeroa::HUTS, 'odoo_id' => null, 'updated_at' => now()->subMinutes(10),
        ]);
        $baieztatua = Bezeroa::factory()->create([
            'egoera' => Bezeroa::BAIEZTATUA, 'updated_at' => now()->subHours(2),
        ]);

        // Egin
        $this->artisan('bezeroak:berriz-saiatu')
            ->expectsOutput('1 bezero berriro ilaran.')
            ->assertSuccessful();

        // Egiaztatu: huts zaharra bakarrik → zain + Job-a
        Queue::assertPushed(SortuPartnerOdoon::class, 1);
        Queue::assertPushed(SortuPartnerOdoon::class, function (SortuPartnerOdoon $job) use ($hutsZaharra) {
            return $job->bezeroa->id === $hutsZaharra->id;
        });
        $this->assertDatabaseHas('bezeroak', ['id' => $hutsZaharra->id, 'egoera' => Bezeroa::ZAIN]);
        $this->assertDatabaseHas('bezeroak', ['id' => $hutsBerria->id, 'egoera' => Bezeroa::HUTS]);
        $this->assertDatabaseHas('bezeroak', ['id' => $baieztatua->id, 'egoera' => Bezeroa::BAIEZTATUA]);
    }
}
