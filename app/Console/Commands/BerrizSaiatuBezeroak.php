<?php

namespace App\Console\Commands;

use App\Jobs\SortuPartnerOdoon;
use App\Models\Bezeroa;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('bezeroak:berriz-saiatu')]
#[Description('Ordubete baino gehiago huts egoeran daramaten bezeroak berriro Odoo-ra bidali.')]
class BerrizSaiatuBezeroak extends Command
{
    public function handle(): int
    {
        // updated_at: failed()-ek egoera "huts" jarri zuen unea.
        $bezeroak = Bezeroa::where('egoera', Bezeroa::HUTS)
            ->where('updated_at', '<', now()->subHour())
            ->get();

        foreach ($bezeroak as $bezeroa) {
            $bezeroa->update(['egoera' => Bezeroa::ZAIN]);
            SortuPartnerOdoon::dispatch($bezeroa);
        }

        $this->info("{$bezeroak->count()} bezero berriro ilaran.");

        return Command::SUCCESS;
    }
}
