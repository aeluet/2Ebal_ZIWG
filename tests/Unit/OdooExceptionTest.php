<?php

namespace Tests\Unit;

use App\Services\Odoo\OdooException;
use PHPUnit\Framework\TestCase;

// Unit testa: klase bakar bat, isolatuta. Ez du Laravel behar.
class OdooExceptionTest extends TestCase
{
    public function test_mezua_eta_egoera_gordetzen_ditu(): void
    {
        // Prestatu + Egin
        $salbuespena = new OdooException('Invalid apikey', 401);

        // Egiaztatu
        $this->assertSame('Invalid apikey', $salbuespena->getMessage());
        $this->assertSame(401, $salbuespena->egoera);
    }

    public function test_egoera_lehenetsia_0_da(): void
    {
        // Prestatu + Egin: egoerarik gabe (konexio-errorea)
        $salbuespena = new OdooException('Ezin da Odoo-rekin konektatu');

        // Egiaztatu
        $this->assertSame(0, $salbuespena->egoera);
    }
}
