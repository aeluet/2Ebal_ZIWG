<?php

namespace App\Jobs;

use App\Models\Bezeroa;
use App\Services\Odoo\OdooClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

// Bezero bat Odoo-n res.partner gisa sortzen du, ilaratik (atzeko planoan).
class SortuPartnerOdoon implements ShouldQueue
{
    // Queueable-k SerializesModels dakar: ilaran bezeroaren id-a bakarrik gordetzen da,
    // eta Job-a exekutatzean bezeroa datu-basetik berriro kargatzen da.
    use Queueable;

    public function __construct(public Bezeroa $bezeroa)
    {
    }

    public function handle(OdooClient $odoo): void
    {
        // Odoo-n sortuta badago jada, ez dago ezer egiteko (ez bikoiztu).
        if ($this->bezeroa->odoo_id) {
            return;
        }

        // OdooException-a EZ dugu harrapatzen: Job-ak huts egin behar du, ilarak berriro saia dadin.
        $odooId = $odoo->create('res.partner', [
            'name' => $this->bezeroa->izena,
            'email' => $this->bezeroa->emaila,
            'phone' => $this->bezeroa->telefonoa ?? false,
        ]);

        $this->bezeroa->update([
            'odoo_id' => $odooId,
            'egoera' => Bezeroa::BAIEZTATUA,
        ]);
    }
}
