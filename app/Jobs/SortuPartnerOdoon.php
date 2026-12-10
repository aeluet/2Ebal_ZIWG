<?php

namespace App\Jobs;

use App\Mail\OngietorriMezua;
use App\Models\Bezeroa;
use App\Services\Odoo\OdooClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

// Bezero bat Odoo-n res.partner gisa sortzen du, ilaratik (atzeko planoan).
class SortuPartnerOdoon implements ShouldQueue
{
    // Queueable-k SerializesModels dakar: ilaran bezeroaren id-a bakarrik gordetzen da,
    // eta Job-a exekutatzean bezeroa datu-basetik berriro kargatzen da.
    use Queueable;

    // Gehienez 3 saiakera.
    public $tries = 3;

    // Saiakeren arteko itxaronaldia (segundotan): 1.etik 2.era 10 s, 2.etik 3.era 30 s.
    // (60 ez da erabiltzen 3 saiakerarekin; $tries igotzen bada, hurrengoak 60 s itxarongo luke.)
    public $backoff = [10, 30, 60];

    public function __construct(public Bezeroa $bezeroa)
    {
    }

    public function handle(OdooClient $odoo): void
    {
        // Odoo-n sortuta badago jada, ez dago ezer egiteko (ez bikoiztu).
        if ($this->bezeroa->odoo_id) {
            return;
        }

        // Idenpotentzia: aurreko saiakera batek partner-a sortu bazuen (baina erantzuna galdu bazen),
        // Odoo-n email horrekin aurkituko dugu. Orduan id hori erabili, ez sortu beste bat.
        $aurkituak = $odoo->searchRead('res.partner', [['email', '=', $this->bezeroa->emaila]], ['id'], 1);

        if ($aurkituak) {
            $odooId = $aurkituak[0]['id'];
        } else {
            // OdooException-a EZ dugu harrapatzen: Job-ak huts egin behar du, ilarak berriro saia dadin.
            $odooId = $odoo->create('res.partner', [
                'name' => $this->bezeroa->izena,
                'email' => $this->bezeroa->emaila,
                'phone' => $this->bezeroa->telefonoa ?? false,
            ]);
        }

        $this->bezeroa->update([
            'odoo_id' => $odooId,
            'egoera' => Bezeroa::BAIEZTATUA,
        ]);

        // Odoo-k baietz esan du: ongietorri-emaila. OngietorriMezua ShouldQueue denez, ilaran geratzen da.
        Mail::to($this->bezeroa->emaila)->send(new OngietorriMezua($this->bezeroa));
    }

    // Saiakera guztiek huts egin ondoren deitzen da (behin bakarrik).
    public function failed(Throwable $e): void
    {
        $this->bezeroa->update(['egoera' => Bezeroa::HUTS]);

        Log::error('Ezin izan da bezeroa Odoo-n sortu', [
            'bezeroa_id' => $this->bezeroa->id,
            'errorea' => $e->getMessage(),
        ]);
    }
}
