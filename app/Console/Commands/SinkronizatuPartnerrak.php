<?php

namespace App\Console\Commands;

use App\Models\Bezeroa;
use App\Services\Odoo\OdooClient;
use App\Services\Odoo\OdooException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('odoo:sinkronizatu-partnerrak')]
#[Description('Odoo-ko partner-ak (emaila dutenak) bezero lokaletara ekarri. Odoo da nagusia.')]
class SinkronizatuPartnerrak extends Command
{
    public function handle(OdooClient $odoo): int
    {
        try {
            $partnerrak = $odoo->searchRead('res.partner', [['email', '!=', false]], ['name', 'email', 'phone'], 200);
        } catch (OdooException $e) {
            $this->error('Ezin izan da Odoo-rekin sinkronizatu: '.$e->getMessage());

            return Command::FAILURE;
        }

        $sortuta = 0;
        $eguneratuta = 0;
        $saltatuta = 0;

        foreach ($partnerrak as $partnerra) {
            // Gatazka: email hori duen beste bezero bat dago lokalean (beste odoo_id batekin).
            // emaila unique da: updateOrCreate-k huts egingo luke. Saltatu eta abisatu.
            $besteBat = Bezeroa::where('emaila', $partnerra['email'])->first();

            if ($besteBat && $besteBat->odoo_id !== $partnerra['id']) {
                $this->warn("Saltatuta: {$partnerra['email']} beste bezero batek du (id {$besteBat->id}).");
                $saltatuta++;

                continue;
            }

            // Odoo da nagusia: odoo_id-z bilatu eta Odoo-ko datuekin gainidatzi.
            $bezeroa = Bezeroa::updateOrCreate(
                ['odoo_id' => $partnerra['id']],
                [
                    'izena' => $partnerra['name'],
                    'emaila' => $partnerra['email'],
                    'telefonoa' => $partnerra['phone'] ?: null, // Odoo-n hutsa false da
                    'egoera' => Bezeroa::BAIEZTATUA,
                ],
            );

            if ($bezeroa->wasRecentlyCreated) {
                $sortuta++;
            } else {
                $eguneratuta++;
            }
        }

        $this->info("{$sortuta} sortuta, {$eguneratuta} eguneratuta, {$saltatuta} saltatuta.");

        return Command::SUCCESS;
    }
}
