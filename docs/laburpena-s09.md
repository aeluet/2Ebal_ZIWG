# S09 laburpena: scheduler-aren muina

Tag-a: `s09-amaiera` (2h saioa).

Helburua: alderantzizko norabidea. Orain arte Laravel → Odoo (Job-a). Orain **Odoo → Laravel**:
Odoo-n (beste norbaitek, Odoo-ren UI-tik) sortutako edo aldatutako partner-ak gure bezeroen taulara
ekarri, **automatikoki**, minutu batzuetan behin.

Saio laburra: komandoa, programazioa eta edukiontzia. Testak eta gatazken azalpen sakona **s10**-en.

## Sortutako / aldatutako fitxategiak

| Fitxategia | Egoera |
|---|---|
| `app/Console/Commands/SinkronizatuPartnerrak.php` | berria (`make:command`) |
| `routes/console.php` | aldatua (`Schedule::command(...)`) |
| `README.md` | aldatua ("Programatzailea (scheduler)" atala) |

```bash
docker compose exec app php artisan make:command SinkronizatuPartnerrak
```

Laravel 13-n `make:command`-ek **atributuak** sortzen ditu (`#[Signature(...)]`, `#[Description(...)]`),
ez `$signature` / `$description` propietateak. Biak baliokideak dira; sortutakoa mantentzen dugu.

## Kodea (live-coding ordenan)

### 1. `app/Console/Commands/SinkronizatuPartnerrak.php`

- `handle(OdooClient $odoo)`: Job-etan eta kontrolatzaileetan bezala, Laravel-ek injektatzen du.
- Domeinua `[['email', '!=', false]]`: Odoo-n "hutsa" `false` da (ez `null`). Benetako dei batekin
  egiaztatua (49 partner, demo datuekin).
- **Odoo da nagusia**: `updateOrCreate(['odoo_id' => ...], [...])`. `odoo_id`-z bilatzen da (ez
  email-ez): Odoo-n emaila aldatzen bada, lokalean ere aldatzen da.
- **Email-gatazkaren babesa** (4 lerro). `emaila` `unique` da lokalean. Odoo-n email bera duten bi
  partner badaude (benetan gertatzen da: gure Odoo-n bi partner-ek dute `aitzole@gmail.com`), bigarrenak
  `updateOrCreate` egitean **`UniqueConstraintViolationException`** jaurtiko luke eta komando osoa
  geldituko litzateke, gainerako partner-ak sinkronizatu gabe. Saltatu eta `$this->warn()`. Sakonago s10-en.
- `wasRecentlyCreated`: `updateOrCreate`-k sortu duen (`true`) edo eguneratu duen (`false`).
- `$partnerra['phone'] ?: null`: Odoo-ren `false` → lokalean `null`.
- `OdooException` → `$this->error()` eta **`Command::FAILURE`** (irteera-kodea 1). Scheduler-ak eta
  cron-ek irteera-kodea ikusten dute, ez testua.
- **Sinkronizazio osoa** (200 partner gehienez), ez inkrementala: beti dena irakurtzen da.

```php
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
```

### 2. `routes/console.php`

`withoutOverlapping()`: sinkronizazio batek 5 minutu baino gehiago iraungo balu, hurrengoa ez da
abiatuko aurrekoa bukatu arte (blokeoa cache-an: `CACHE_STORE=database`).

**Klasean `everyMinute()`** erabili emaitza azkar ikusteko (5 minutu itxarotea luzeegia da). Tag-ean
`everyFiveMinutes()` geratzen da.

```php
<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Odoo-ko partner-ak bezero lokaletara, 5 minuturo.
// withoutOverlapping(): aurrekoa oraindik martxan badago, ez abiarazi beste bat.
// Klasean everyMinute() erabili, emaitza azkar ikusteko.
Schedule::command('odoo:sinkronizatu-partnerrak')->everyFiveMinutes()->withoutOverlapping();
```

## Scheduler-a edukiontzian

```bash
docker compose --profile scheduler up -d
docker compose logs -f scheduler
```

`scheduler` zerbitzua (s00-tik `docker-compose.yml`-n): `php artisan schedule:work`. Minuturo
`schedule:run` exekutatzen du **prozesu berri batean**: worker-ak ez bezala, kode-aldaketak
automatikoki hartzen ditu (ez dago `queue:restart`-en baliokiderik behar).

**Zergatik `schedule:work` eta ez cron?** Edukiontzi batean cron instalatu eta konfiguratu behar
litzateke (beste prozesu bat, beste konfigurazio bat, logak beste toki batean). `schedule:work` artisan
komando arrunt bat da: edukiontziaren prozesu nagusia, `docker compose logs`-ekin ikusten da.
**Ekoizpenean** cron lerro bakar bat (ez inplementatu):

```
* * * * * cd /bidea/proiektura && php artisan schedule:run >> /dev/null 2>&1
```

Cron-ek minuturo `schedule:run` deitzen du; Laravel-ek erabakitzen du zer dagoen garaiz. Programazio
guztia kodean (`routes/console.php`) dago, git-en, ez zerbitzariko crontab-ean.

## Egiaztapena

```
$ php artisan schedule:list
  */5 * * * *  php artisan odoo:sinkronizatu-partnerrak  Next Due: 3 minutu barru

# Eskuz, lehen aldiz (aurreko saioetako 6 bezero jada Odoo-n zeuden → eguneratuta)
$ php artisan odoo:sinkronizatu-partnerrak
Saltatuta: aitzole@gmail.com beste bezero batek du (id 11).
42 sortuta, 6 eguneratuta, 1 saltatuta.
$ echo $?
0

# Bigarren aldiz: dena eguneratuta
$ php artisan odoo:sinkronizatu-partnerrak
Saltatuta: aitzole@gmail.com beste bezero batek du (id 11).
0 sortuta, 48 eguneratuta, 1 saltatuta.

# Scheduler-a piztuta (everyMinute klasean bezala)
$ docker compose --profile scheduler up -d
15:57:04  Odoo-n partner berria: "Odoo Berria Proba" / odoo.berria@antzokia.eus → id 56
$ docker compose logs scheduler
   INFO  Running scheduled tasks.
  2026-12-10 14:58:00 Running ['artisan' odoo:sinkronizatu-partnerrak]  334.01ms DONE
  ⇂ '/usr/local/bin/php' 'artisan' odoo:sinkronizatu-partnerrak > '/dev/null' 2>&1
/bezeroak: Odoo Berria Proba · odoo.berria@antzokia.eus · baieztatua · 56

15:58:25  Odoo-n izena aldatu: id 56 → "Odoo Izena Aldatuta"
  2026-12-10 14:59:00 Running ['artisan' odoo:sinkronizatu-partnerrak]  206.66ms DONE
/bezeroak: Odoo Izena Aldatuta · odoo.berria@antzokia.eus · baieztatua · 56

# Scheduler-a itzalita
$ docker compose stop scheduler
Odoo-n partner berria: "Scheduler Gabe" → id 57
(65 s geroago) /bezeroak-en "Scheduler Gabe": 0 aldiz
$ php artisan odoo:sinkronizatu-partnerrak
Saltatuta: aitzole@gmail.com beste bezero batek du (id 11).
1 sortuta, 49 eguneratuta, 1 saltatuta.
/bezeroak-en "Scheduler Gabe": 1 aldiz

# Odoo erorita
$ docker compose stop odoo
$ php artisan odoo:sinkronizatu-partnerrak
Ezin izan da Odoo-rekin sinkronizatu: Ezin da Odoo-rekin konektatu: cURL error 6: Could not resolve host: odoo (...)
$ echo $?
1

$ php artisan schedule:test --name=odoo:sinkronizatu-partnerrak
  Running ['artisan' odoo:sinkronizatu-partnerrak] ............. 254.72ms DONE
  ⇂ '/usr/local/bin/php' 'artisan' odoo:sinkronizatu-partnerrak > '/dev/null' 2>&1

$ php artisan test
  Tests:    31 passed (82 assertions)       ← aurrekoak berde; komandoaren testak s10-en
```

Oharra: scheduler-ak komandoaren irteera `/dev/null`-era bidaltzen du (ikus `⇂` lerroa): "X sortuta..."
mezua ez da `docker compose logs`-en ageri. Ikusi nahi izanez gero, eskuz exekutatu edo
`->appendOutputTo(storage_path('logs/sinkronizazioa.log'))` (s11, logak).

## Arazoak eta ikasleen akats posibleak

- **Scheduler-a ez dago piztuta** → ez da ezer gertatzen, errorerik gabe. `docker compose ps`.
- **`schedule:run` behin exekutatu eta ezer ez** → `schedule:run`-ek garaiz dauden atazak bakarrik
  exekutatzen ditu (`everyFiveMinutes` → minutu 0, 5, 10...). Probatzeko: `schedule:test`.
- **Gatazkaren babesik gabe** → `UniqueConstraintViolationException` lehen email bikoiztuan, eta
  ondorengo partner-ak ez dira sinkronizatzen.
- **`email` `!=` `null`** domeinuan → Odoo-k ez du `null` ulertzen; `false` erabili.
- **`'email', '!=', false` gabe** → emailik gabeko partner-ak (enpresak, helbideak...) `emaila`
  derrigorrezkoarekin talka egiten dute (`NOT NULL`).
- **Email-ez bilatzea `updateOrCreate`-n** (`['emaila' => ...]`) → Odoo-n emaila aldatzen bada,
  bezero berri bat sortzen da eta `odoo_id` bikoiztua → errorea.
- **Ordu-zona**: logetan UTC (`14:58`), gure erlojuan 15:58. `config/app.php` → `timezone`.
- **`withoutOverlapping()` eta blokeo itsatsia**: komandoa erdian hiltzen bada, blokeoak 24 h iraun
  dezake. `php artisan schedule:clear-cache`.
