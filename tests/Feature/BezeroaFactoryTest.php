<?php

namespace Tests\Feature;

use App\Models\Bezeroa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// RefreshDatabase: test bakoitzaren aurretik datu-basea hutsik eta migrazioak eginda (SQLite memorian).
class BezeroaFactoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_factoryak_bezeroak_sortzen_ditu_testen_datu_basean(): void
    {
        // Prestatu: datu-basea hutsik dago (RefreshDatabase)
        $this->assertDatabaseCount('bezeroak', 0);

        // Egin
        Bezeroa::factory()->count(3)->create();

        // Egiaztatu
        $this->assertDatabaseCount('bezeroak', 3);
        $this->assertSame('sqlite', config('database.default'));
    }
}
