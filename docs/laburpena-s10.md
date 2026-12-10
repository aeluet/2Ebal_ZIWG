# S10 laburpena: scheduler-a osatu + email-aren hasiera

Tag-a: `s10-amaiera` (3h saioa, 4. astea).

1. zatia (≈1h): s09ko komandoaren **testak**, eta ilara + scheduler-a elkarrekin:
   `bezeroak:berriz-saiatu` (huts egindako bezeroak orduro berriro saiatu).
2. zatia (≈2h): **ongietorri-emaila**, Odoo-k bezeroa baieztatu ondoren, ilaratik, Mailpit-en ikusita.

## Sortutako / aldatutako fitxategiak

| Fitxategia | Egoera |
|---|---|
| `tests/Feature/SinkronizatuPartnerrakTest.php` | berria (`make:test`) |
| `app/Console/Commands/BerrizSaiatuBezeroak.php` | berria (`make:command`) |
| `routes/console.php` | aldatua (`hourly()`) |
| `tests/Feature/BerrizSaiatuBezeroakTest.php` | berria (`make:test`) |
| `app/Mail/OngietorriMezua.php` | berria (`make:mail --markdown`) |
| `resources/views/mail/ongietorria.blade.php` | berria (`make:mail`-ek sortua) |
| `app/Jobs/SortuPartnerOdoon.php` | aldatua (`Mail::to()->send()`) |
| `tests/Feature/OngietorriMezuaTest.php` | berria (`make:test`) |
| `tests/Feature/SortuPartnerOdoonTest.php` | aldatua (bi email-test) |
| `README.md` | aldatua (berriz-saiatu eta Mailpit) |

`.env.example` ez da aldatu: `MAIL_MAILER=smtp`, `MAIL_HOST=mailpit`, `MAIL_PORT=1025` s00-tik daude.

```bash
docker compose exec app php artisan make:test SinkronizatuPartnerrakTest
docker compose exec app php artisan make:command BerrizSaiatuBezeroak
docker compose exec app php artisan make:test BerrizSaiatuBezeroakTest
docker compose exec app php artisan make:mail OngietorriMezua --markdown=mail.ongietorria
docker compose exec app php artisan make:test OngietorriMezuaTest
```

## 1. zatia: scheduler-a osatu

### 1. `tests/Feature/SinkronizatuPartnerrakTest.php`

`$this->artisan('...')`: komandoa testaren barruan exekutatzen du. Kateatuta:
`expectsOutput()` (lerro osoa), `expectsOutputToContain()` (zati bat), `assertSuccessful()` (0) /
`assertFailed()` (1). Odoo faltsua `Http::fake()`-rekin, beti bezala.

**Gatazkaren testa, sakonago** (s09-n laburki ikusita). Lokalean `ane@` dago `odoo_id = 7`-rekin.
Odoo-k `id = 8` dakar email berarekin (Odoo-n bi partner email berarekin: enpresa eta kontaktua, edo
akats bat). Zer egin?
- `odoo_id = 8` bilatu → ez dago → **sortu** `ane@`-rekin → `emaila` unique → **salbuespena**, eta
  komandoa erdian gelditzen da: `iker@` (atzetik dator) ez da inoiz sinkronizatzen.
- Gainidatzi `odoo_id = 7` bezeroa 8-ren datuekin? Odoo-ko beste partner bat da: datuak nahastuko genituzke.
- **Saltatu eta abisatu**: lokala ez da ukitzen, gainerakoak sinkronizatzen dira, eta `warn`-ak
  pertsona bati esaten dio Odoo-n zerbait konpondu behar dela. Hori aukeratu dugu.

Testak hiru gauza egiaztatzen ditu: `Ane` ukitu gabe, `Iker` sortuta (komandoak **jarraitu** du) eta
`8` ez dago.

```php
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
```

### 2. `app/Console/Commands/BerrizSaiatuBezeroak.php`

Ilara eta scheduler-a **elkarrekin**: scheduler-ak orduro komando bat exekutatzen du, eta komandoak
Job-ak uzten ditu ilaran. `updated_at < now()->subHour()`: `failed()`-ek egoera `huts` jarri zuenetik
ordubete baino gehiago (Odoo-ri denbora eman konpontzeko; `huts` berriak ez).

```php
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
```

### 3. `routes/console.php`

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

// Ilara eta scheduler-a elkarrekin: huts egindako bezeroak orduro berriro saiatu.
Schedule::command('bezeroak:berriz-saiatu')->hourly();
```

### 4. `tests/Feature/BerrizSaiatuBezeroakTest.php`

`updated_at` Factory-ari pasatzen zaio: Eloquent-ek ez du gainidazten, guk jarri badugu.
`Queue::assertPushed(SortuPartnerOdoon::class, 1)`: zehazki **behin**.

```php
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
```

## 2. zatia: email-a

### 5. `app/Mail/OngietorriMezua.php`

- `make:mail ... --markdown=mail.ongietorria`: Mailable-a eta Markdown txantiloia batera.
- **`implements ShouldQueue`** (sortutako eskeletoak `use`-a dakar, baina ez `implements`-a: guk gehitu).
  Horri esker `Mail::to()->send()`-ek **ez du bidaltzen, ilaran uzten du**. SMTP zerbitzaria motel edo
  erorita badago, Job-a ez da blokeatzen; emailak bere saiakerak ditu.
- `public Bezeroa $bezeroa`: public propietateak automatikoki txantiloira pasatzen dira.
  `SerializesModels`: ilaran id-a bakarrik (Job-ean bezala).
- `attachments()` kendu da (ez dugu erabiltzen).

```php
<?php

namespace App\Mail;

use App\Models\Bezeroa;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

// Ongietorri-emaila, Odoo-k bezeroa baieztatu ondoren.
// ShouldQueue: send() egitean ez da berehala bidaltzen, ilaran uzten da (worker-ak bidaliko du).
class OngietorriMezua extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    // public propietateak automatikoki txantiloira pasatzen dira: $bezeroa.
    public function __construct(public Bezeroa $bezeroa)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Ongi etorri Bergarako Antzokira!',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.ongietorria',
        );
    }
}
```

### 6. `resources/views/mail/ongietorria.blade.php`

`<x-mail::message>`, `<x-mail::button>`: Laravel-en Markdown osagaiak (HTML eta testu-bertsioa,
estiloekin). Euskaraz.

```blade
<x-mail::message>
# Kaixo, {{ $bezeroa->izena }}!

Eskerrik asko Bergarako Antzokiaren bezero egiteagatik. Zure datuak jaso ditugu:

- **Emaila:** {{ $bezeroa->emaila }}
- **Telefonoa:** {{ $bezeroa->telefonoa ?? '—' }}

Laster jasoko dituzu gure programazioaren berriak.

<x-mail::button :url="config('app.url')">
Ikusi programazioa
</x-mail::button>

Ondo izan,<br>
{{ config('app.name') }}
</x-mail::message>
```

### 7. `app/Jobs/SortuPartnerOdoon.php` (osorik)

Email-a **`update()` ondoren**: Odoo-k baietz esan eta lokalean gorde ondoren bakarrik. Odoo-k huts
egiten badu, salbuespena lehenago jaurtitzen da eta lerro honetara ez da iristen → email-ik ez.

```php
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
```

### 8. `tests/Feature/OngietorriMezuaTest.php`

Mailable-a bidali gabe testatu: `assertHasSubject()`, `assertSeeInHtml()`.

```php
<?php

namespace Tests\Feature;

use App\Mail\OngietorriMezua;
use App\Models\Bezeroa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Mailable-a bera: gaia eta edukia (bidali gabe).
class OngietorriMezuaTest extends TestCase
{
    use RefreshDatabase;

    public function test_mezuak_bezeroaren_izena_eta_emaila_ditu(): void
    {
        // Prestatu
        $bezeroa = Bezeroa::factory()->create(['izena' => 'Ane', 'emaila' => 'ane@antzokia.eus']);

        // Egin
        $mezua = new OngietorriMezua($bezeroa);

        // Egiaztatu
        $mezua->assertHasSubject('Ongi etorri Bergarako Antzokira!');
        $mezua->assertSeeInHtml('Kaixo, Ane!');
        $mezua->assertSeeInHtml('ane@antzokia.eus');
    }
}
```

### 9. `tests/Feature/SortuPartnerOdoonTest.php` (osorik)

`Mail::fake()`: emailak ez dira bidaltzen, gorde egiten dira. **`assertQueued`, ez `assertSent`**:
`ShouldQueue` duen Mailable bat "queued" gisa erregistratzen da. `assertSent` erabiliz gero, testak
huts egiten du (ikasleen akats ohikoa).

```php
<?php

namespace Tests\Feature;

use App\Jobs\SortuPartnerOdoon;
use App\Mail\OngietorriMezua;
use App\Models\Bezeroa;
use App\Services\Odoo\OdooClient;
use App\Services\Odoo\OdooException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// SortuPartnerOdoon Job-a, zuzenean exekutatuta (ilararik gabe): handle() eta failed().
// Eta "Berriz saiatu" ibilbidea.
class SortuPartnerOdoonTest extends TestCase
{
    use RefreshDatabase;

    // Job-a exekutatu, worker-ak egingo lukeen bezala.
    private function exekutatu(Bezeroa $bezeroa): void
    {
        (new SortuPartnerOdoon($bezeroa))->handle(app(OdooClient::class));
    }

    public function test_odoo_k_id_bat_itzultzen_badu_odoo_id_eta_baieztatua_gordetzen_dira(): void
    {
        // Prestatu: Odoo-n ez dago email hori (bilaketa hutsa), eta create-k 42 itzultzen du
        Http::fake([
            'odoo.test/json/2/res.partner/search_read' => Http::response([]),
            'odoo.test/json/2/res.partner/create' => Http::response([42]),
        ]);
        $bezeroa = Bezeroa::factory()->create([
            'izena' => 'Ane',
            'emaila' => 'ane@antzokia.eus',
            'odoo_id' => null,
            'egoera' => Bezeroa::ZAIN,
        ]);

        // Egin
        $this->exekutatu($bezeroa);

        // Egiaztatu: Odoo-ri bidali zaizkion datuak eta lokaleko egoera
        Http::assertSent(function (Request $request) {
            return $request->url() === 'http://odoo.test/json/2/res.partner/create'
                && $request['vals_list'][0]['name'] === 'Ane'
                && $request['vals_list'][0]['email'] === 'ane@antzokia.eus';
        });
        $this->assertDatabaseHas('bezeroak', [
            'id' => $bezeroa->id,
            'odoo_id' => 42,
            'egoera' => Bezeroa::BAIEZTATUA,
        ]);
    }

    public function test_odoo_n_email_hori_badago_ez_da_create_ik_bidaltzen_eta_id_hori_gordetzen_da(): void
    {
        // Prestatu: aurreko saiakera batek sortu zuen (7 id-arekin), baina erantzuna galdu zen
        Http::fake([
            'odoo.test/json/2/res.partner/search_read' => Http::response([['id' => 7]]),
        ]);
        $bezeroa = Bezeroa::factory()->create([
            'emaila' => 'ane@antzokia.eus',
            'odoo_id' => null,
            'egoera' => Bezeroa::ZAIN,
        ]);

        // Egin
        $this->exekutatu($bezeroa);

        // Egiaztatu: email-ez bilatu da, ez da create-rik bidali, eta 7 gorde da
        Http::assertSent(function (Request $request) {
            return $request->url() === 'http://odoo.test/json/2/res.partner/search_read'
                && $request['domain'] === [['email', '=', 'ane@antzokia.eus']];
        });
        Http::assertNotSent(function (Request $request) {
            return str_ends_with($request->url(), '/create');
        });
        $this->assertDatabaseHas('bezeroak', [
            'id' => $bezeroa->id,
            'odoo_id' => 7,
            'egoera' => Bezeroa::BAIEZTATUA,
        ]);
    }

    public function test_odoo_id_badu_jada_ez_zaio_odoo_ri_deitzen(): void
    {
        // Prestatu
        Http::fake();
        $bezeroa = Bezeroa::factory()->create(['odoo_id' => 42]);

        // Egin
        $this->exekutatu($bezeroa);

        // Egiaztatu
        Http::assertNothingSent();
    }

    public function test_odoo_erorita_badago_salbuespena_jaurtitzen_da(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::failedConnection(),
        ]);
        $bezeroa = Bezeroa::factory()->create(['odoo_id' => null, 'egoera' => Bezeroa::ZAIN]);

        // Egiaztatu: Job-ak ez du errorea isilik harrapatzen (ilarak berriro saiatu behar du)
        $this->expectException(OdooException::class);

        // Egin
        $this->exekutatu($bezeroa);
    }

    public function test_failed_ek_bezeroa_huts_egoeran_uzten_du(): void
    {
        // Prestatu
        $bezeroa = Bezeroa::factory()->create(['odoo_id' => null, 'egoera' => Bezeroa::ZAIN]);

        // Egin: ilarak hau egiten du azken saiakerak huts egin ondoren
        (new SortuPartnerOdoon($bezeroa))->failed(new OdooException('Invalid apikey', 401));

        // Egiaztatu
        $this->assertDatabaseHas('bezeroak', [
            'id' => $bezeroa->id,
            'egoera' => Bezeroa::HUTS,
        ]);
    }

    public function test_berriz_saiatu_huts_dagoen_bezeroa_zain_jartzen_du_eta_job_a_bidaltzen_du(): void
    {
        // Prestatu
        Queue::fake();
        $bezeroa = Bezeroa::factory()->create(['odoo_id' => null, 'egoera' => Bezeroa::HUTS]);

        // Egin
        $erantzuna = $this->post("/bezeroak/{$bezeroa->id}/berriz-saiatu");

        // Egiaztatu
        $this->assertDatabaseHas('bezeroak', ['id' => $bezeroa->id, 'egoera' => Bezeroa::ZAIN]);
        Queue::assertPushed(SortuPartnerOdoon::class, function (SortuPartnerOdoon $job) use ($bezeroa) {
            return $job->bezeroa->id === $bezeroa->id;
        });
        $erantzuna->assertRedirect(route('bezeroak.index'));
    }

    public function test_berriz_saiatu_baieztatua_dagoen_bezeroarekin_ez_du_ezer_bidaltzen(): void
    {
        // Prestatu
        Queue::fake();
        $bezeroa = Bezeroa::factory()->create(['odoo_id' => 42, 'egoera' => Bezeroa::BAIEZTATUA]);

        // Egin
        $erantzuna = $this->post("/bezeroak/{$bezeroa->id}/berriz-saiatu");

        // Egiaztatu: egoera ez da aldatu eta ez da Job-ik bidali
        Queue::assertNothingPushed();
        $this->assertDatabaseHas('bezeroak', ['id' => $bezeroa->id, 'egoera' => Bezeroa::BAIEZTATUA]);
        $erantzuna->assertSessionHas('errorea');
    }

    public function test_odoo_k_baietz_esaten_badu_ongietorri_emaila_ilaran_uzten_da(): void
    {
        // Prestatu
        Mail::fake();
        Http::fake([
            'odoo.test/json/2/res.partner/search_read' => Http::response([]),
            'odoo.test/json/2/res.partner/create' => Http::response([42]),
        ]);
        $bezeroa = Bezeroa::factory()->create([
            'emaila' => 'ane@antzokia.eus',
            'odoo_id' => null,
            'egoera' => Bezeroa::ZAIN,
        ]);

        // Egin
        $this->exekutatu($bezeroa);

        // Egiaztatu: ilaran (ShouldQueue), bezeroari zuzenduta
        Mail::assertQueued(OngietorriMezua::class, function (OngietorriMezua $mezua) {
            return $mezua->hasTo('ane@antzokia.eus');
        });
    }

    public function test_odoo_k_huts_egiten_badu_ez_da_emailik_bidaltzen(): void
    {
        // Prestatu
        Mail::fake();
        Http::fake([
            'odoo.test/*' => Http::failedConnection(),
        ]);
        $bezeroa = Bezeroa::factory()->create(['odoo_id' => null, 'egoera' => Bezeroa::ZAIN]);

        // Egin: Job-ak huts egiten du (salbuespena)
        try {
            $this->exekutatu($bezeroa);
        } catch (OdooException $e) {
            // espero zen
        }

        // Egiaztatu
        Mail::assertNothingQueued();
        Mail::assertNothingSent();
    }
}
```

```
$ php artisan test
  Tests:    39 passed (112 assertions)

$ docker compose stop odoo && php artisan test
  Tests:    39 passed (112 assertions)          ← Odoo itzalita ere berde
```

## Egiaztapena

```
$ php artisan schedule:list
  */5 * * * *  php artisan odoo:sinkronizatu-partnerrak  Next Due: 2 minutu barru
  0   * * * *  php artisan bezeroak:berriz-saiatu .. Next Due: 57 minutu barru

# Worker-ak kode berria hartu dezan
$ php artisan queue:restart

# 1) Bezero berria → Odoo-k baietz → ongietorri-emaila Mailpit-en
POST /bezeroak "Maite Emaila" / maite.emaila@antzokia.eus / 943444555
  15:03:10 App\Jobs\SortuPartnerOdoon 11 database default  190.02ms 34MB DONE
  15:03:10 App\Mail\OngietorriMezua 12 database default .... RUNNING      ← emaila, ilarako beste Job bat
  15:03:11 App\Mail\OngietorriMezua 12 database default  165.53ms 38.5MB DONE
```

**Mailpit-en (http://localhost:8025)**: mezu bat, `antzokia@example.com` → `maite.emaila@antzokia.eus`,
gaia **"Ongi etorri Bergarako Antzokira!"**. Goiburuan aplikazioaren izena (Bergarako Antzokia),
"Kaixo, Maite Emaila!" izenburua, emaila eta telefonoa zerrendan, **"Ikusi programazioa"** botoi urdina
(`http://localhost:8000`-ra), "Ondo izan, Bergarako Antzokia" eta oina "© 2026 Bergarako Antzokia.
All rights reserved." (Laravel-en txantiloiaren oina, ingelesez). Testu-bertsioa:

```
Bergarako Antzokia: http://localhost:8000

# Kaixo, Maite Emaila!

Eskerrik asko Bergarako Antzokiaren bezero egiteagatik. Zure datuak jaso ditugu:

- **Emaila:** maite.emaila@antzokia.eus
- **Telefonoa:** 943444555

Laster jasoko dituzu gure programazioaren berriak.

Ikusi programazioa: http://localhost:8000

Ondo izan,
Bergarako Antzokia

© 2026 Bergarako Antzokia. All rights reserved.
```

```
# 2) Odoo erorita → email-ik ez
$ docker compose stop odoo
POST /bezeroak "Peru Erorita"
  15:03:23 App\Jobs\SortuPartnerOdoon 13 ...  84.54ms FAIL
  15:03:35 App\Jobs\SortuPartnerOdoon 14 ...   8.43ms FAIL
  15:04:05 App\Jobs\SortuPartnerOdoon 15 ...  26.89ms FAIL
bezeroak: 52 · Peru Erorita · huts · NULL · updated_at 15:04:05
Mailpit: 0 mezu

# 3) Orduroko berriz-saiatzea
$ docker compose start odoo
$ php artisan bezeroak:berriz-saiatu
0 bezero berriro ilaran.                         ← huts berria da (< 1 h): oraindik ez

(klaserako: ordua atzera eraman)  UPDATE bezeroak SET updated_at = NOW() - INTERVAL 2 HOUR WHERE id = 52;

$ php artisan schedule:test --name=bezeroak:berriz-saiatu
  Running ['artisan' bezeroak:berriz-saiatu] ................... 213.39ms DONE
  ⇂ '/usr/local/bin/php' 'artisan' bezeroak:berriz-saiatu > '/dev/null' 2>&1
  15:04:35 App\Jobs\SortuPartnerOdoon 16 database default  108.35ms 40.5MB DONE
  15:04:35 App\Mail\OngietorriMezua 17 database default  57.35ms 40.5MB DONE
bezeroak: 52 · Peru Erorita · baieztatua · 59
Mailpit: 15:04:35 → peru.erorita@antzokia.eus  "Ongi etorri Bergarako Antzokira!"
```

`schedule:test` (izenik gabe) zerrenda bat erakusten du aukeratzeko; `--name`-rekin zuzenean.

## Arazoak eta ikasleen akats posibleak

- **Worker-a ez da berrabiarazi** → Job zaharrak ez du emailik bidaltzen. `queue:restart`.
- **`implements ShouldQueue` ahaztea Mailable-an** → emaila Job-aren barruan bidaltzen da
  (sinkronoan); testean `assertQueued` gorri, `assertSent` berde.
- **`assertSent` `ShouldQueue` Mailable batekin** → gorri ("The expected [...] mailable was not sent").
- **`MAIL_HOST=localhost`** `.env`-n → edukiontziaren barruan `localhost` `app` bera da: "Connection
  refused". `mailpit` (zerbitzuaren izena).
- **`MAIL_MAILER=log`** → emailak `storage/logs/laravel.log`-en, ez Mailpit-en.
- **Email-a `update()` aurretik jartzea** → DB-ko `update`-ak huts egiten badu, emaila bidalita
  egongo litzateke baina bezeroa `zain`; hurrengo saiakeran **bigarren** email bat. Ordena: Odoo → DB → emaila.

- **Sinkronizazioaren bezero berriek ez dute emailik jasotzen**: emaila Job-ean dago, ez komandoan.
  Nahita: Odoo-tik datozenak ez dira "bezero berriak" guretzat (eztabaidatzeko).
- **`updated_at` Factory-an** ez du eraginik `create()` ondoren `touch()` edo `update()` egiten bada.
