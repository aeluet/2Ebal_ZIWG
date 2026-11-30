<?php

namespace Tests\Feature;

use App\Models\Produktua;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// RefreshDatabase: test bakoitzaren aurretik datu-basea hutsik eta migrazioak eginda (SQLite memorian).
class ProduktuaFactoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_factoryak_produktuak_sortzen_ditu_testen_datu_basean(): void
    {
        // Prestatu: datu-basea hutsik dago (RefreshDatabase)
        $this->assertDatabaseCount('produktuak', 0);

        // Egin
        Produktua::factory()->count(3)->create();

        // Egiaztatu
        $this->assertDatabaseCount('produktuak', 3);
    }
}
