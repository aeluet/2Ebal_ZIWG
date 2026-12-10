# S08 laburpena: huts egiten duenean

Tag-a: `s08-amaiera` (2h saioa).

Helburua: S7ko Job-a sendotu. Zer gertatzen da Odoo-k behin eta berriz huts egiten badu (gaki
okerra, Odoo luzaroan erorita)? Eta Odoo-k partner-a sortu badu baina erantzuna galdu bada?

- Saiakerak eta itxaronaldiak **Job-ean** (`$tries`, `$backoff`), ez komando-lerroan.
- `failed()`: saiakera guztiek huts egin ondoren, bezeroa `huts` egoeran eta errorea log-ean.
- **Idenpotentzia benetakoa**: `create` aurretik, Odoo-n email-ez bilatu.
- "Berriz saiatu" botoia `huts` egoerako bezeroetan.
- `queue:failed`, `queue:retry`, `queue:flush`, `queue:restart`.

## Sortutako / aldatutako fitxategiak

| Fitxategia | Egoera |
|---|---|
| `app/Jobs/SortuPartnerOdoon.php` | aldatua (`$tries`, `$backoff`, idenpotentzia, `failed()`) |
| `docker-compose.yml` | aldatua (`queue`: `queue:work --verbose` eta `restart: unless-stopped`) |
| `app/Http/Controllers/BezeroaController.php` | aldatua (`berrizSaiatu`) |
| `routes/web.php` | aldatua (`POST /bezeroak/{bezeroa}/berriz-saiatu`) |
| `resources/views/bezeroak/index.blade.php` | aldatua (botoia eta errore-mezua) |
| `tests/Feature/SortuPartnerOdoonTest.php` | berria (`make:test`) |
| `tests/Feature/BezeroakZerrendaTest.php` | aldatua (botoiaren testa) |
| `README.md` | aldatua ("Huts egiten duenean" atala) |

## Kodea (live-coding ordenan)

### 1. `app/Jobs/SortuPartnerOdoon.php`

- **`$tries = 3`**: gehienez 3 saiakera. **`$backoff = [10, 30, 60]`**: 1.etik 2.era 10 s, 2.etik 3.era
  30 s. Hiru saiakerarekin bi itxaronaldi bakarrik daude: **60a ez da erabiltzen** (`$tries` 4 balitz,
  bai). Benetako neurketa: hiru saiakerak ~42 s-ko tartean (ikus Egiaztapena).
- **`failed(Throwable $e)`**: Laravel-ek behin deitzen du, **azken** saiakerak huts egin ondoren (ez
  saiakera bakoitzean). Bezeroa `huts` jarri eta `Log::error()` bezeroaren id-arekin.
- **Idenpotentzia benetakoa.** Adibide konkretua:
  1. Worker-ak `create` bidaltzen dio Odoo-ri. Odoo motel dago: partner-a **sortzen du** (id 55),
     baina 10 s pasa dira eta gure `timeout(10)`-ek salbuespena jaurtitzen du.
  2. Guretzat Job-ak huts egin du: `odoo_id` hutsik, bezeroa `zain`.
  3. 10 s geroago, 2. saiakera. Bilaketarik gabe, `create` berriro → **bigarren partner bat** (id 56),
     izen eta email berarekin. Odoo-n bikoiztua!
  4. Bilaketarekin: `search_read [['email', '=', 'leire@...']]` → `[{"id": 55}]` → 55 gorde, `create`-rik ez.

  S7ko `odoo_id` egiaztapenak ez du kasu hau babesten: `odoo_id` hutsik dago, erantzuna galdu zelako.

```php
<?php

namespace App\Jobs;

use App\Models\Bezeroa;
use App\Services\Odoo\OdooClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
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

### 2. `docker-compose.yml` (`queue` zerbitzua)

Aukerak bi tokitan egoteak nahasten du (`--tries=3` komandoan eta `$tries` Job-ean: zein da nagusia?
Job-ekoa). Komandoa sinplifikatzen dugu: `queue:work --verbose` (`--verbose`: Job-aren id-a, ilara eta
memoria log-ean).

**`restart: unless-stopped`**: `queue:restart`-ek ez du worker-a berrabiarazten, **gelditu** egiten du
(lan uneko Job-a bukatu ondoren). Ekoizpenean Supervisor-ek edo systemd-k berriro abiarazten du;
hemen Docker-ek. Hau gabe, `queue:restart` ondoren `queue` edukiontzia itzalita geratzen da.

```yaml
  # Ilarako langilea. 3. astean aktibatzen da: docker compose --profile queue up -d
  # Saiakerak eta itxaronaldiak Job-ean definitzen dira ($tries, $backoff), ez hemen.
  # restart: queue:restart-ek worker-a gelditzen du; Docker-ek berriro abiarazten du (kode berriarekin).
  queue:
    <<: *laravel
    profiles: ["queue"]
    restart: unless-stopped
    command: php artisan queue:work --verbose
```

Aldatu ondoren: `docker compose --profile queue up -d` (edukiontzia berriro sortzen du).

### 3. `app/Http/Controllers/BezeroaController.php`

`berrizSaiatu(Bezeroa $bezeroa)`: **route model binding** (`{bezeroa}` → `Bezeroa::findOrFail()`).
`huts` egoeran ez badago, ezer ez (bestela botoia bi aldiz sakatuta bi Job bidaliko lirateke).

**Autentifikaziorik ez oraindik**: edonork sakatu dezake botoia. Ekoizpenean admin-entzat bakarrik
izan behar luke (`auth` middleware-a + baimen bat). Ez da hilabete honetako gaia.

```php
<?php

namespace App\Http\Controllers;

use App\Http\Requests\GordeBezeroaRequest;
use App\Jobs\SortuPartnerOdoon;
use App\Models\Bezeroa;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class BezeroaController extends Controller
{
    // GET /bezeroak: bezero lokalen zerrenda, bakoitza bere egoerarekin.
    public function index(): View
    {
        return view('bezeroak.index', [
            'bezeroak' => Bezeroa::latest()->get(),
        ]);
    }

    // GET /bezeroak/sortu: formularioa.
    public function create(): View
    {
        return view('bezeroak.create');
    }

    // POST /bezeroak: bezeroa orain gorde, Odoo-ra gero bidali (ilaratik).
    public function store(GordeBezeroaRequest $request): RedirectResponse
    {
        // 1. Balidazioa: GordeBezeroaRequest-ek egiten du, metodoa exekutatu aurretik.
        $datuak = $request->validated();

        // 2. Lokalean gorde, "zain" egoeran. Odoo-k ez du zertan piztuta egon.
        $bezeroa = Bezeroa::create([
            'izena' => $datuak['izena'],
            'emaila' => $datuak['emaila'],
            'telefonoa' => $datuak['telefonoa'] ?? null,
            'egoera' => Bezeroa::ZAIN,
        ]);

        // 3. Odoo-ra bidaltzeko lana ilaran utzi. Worker-ak egingo du.
        SortuPartnerOdoon::dispatch($bezeroa);

        // 4. Berehala erantzun.
        return redirect()
            ->route('bezeroak.index')
            ->with('arrakasta', "{$bezeroa->izena} bezeroa gorde da. Odoo-ra bidaltzen ari gara.");
    }

    // POST /bezeroak/{bezeroa}/berriz-saiatu: "huts" egoeran dagoen bezeroa berriro ilarara.
    // Kontuz: ekoizpenean admin-entzat bakarrik izan beharko luke (autentifikazioa, 4. astetik aurrera).
    public function berrizSaiatu(Bezeroa $bezeroa): RedirectResponse
    {
        if ($bezeroa->egoera !== Bezeroa::HUTS) {
            return back()->with('errorea', "{$bezeroa->izena} bezeroa ez dago huts egoeran.");
        }

        $bezeroa->update(['egoera' => Bezeroa::ZAIN]);
        SortuPartnerOdoon::dispatch($bezeroa);

        return redirect()
            ->route('bezeroak.index')
            ->with('arrakasta', "{$bezeroa->izena} bezeroa berriro bidaltzen ari gara Odoo-ra.");
    }
}
```

### 4. `routes/web.php`

```php
<?php

use App\Http\Controllers\BezeroaController;
use App\Http\Controllers\OdooPartnerController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/partnerrak', [OdooPartnerController::class, 'index'])->name('partnerrak.index');

Route::get('/bezeroak', [BezeroaController::class, 'index'])->name('bezeroak.index');
Route::get('/bezeroak/sortu', [BezeroaController::class, 'create'])->name('bezeroak.create');
Route::post('/bezeroak', [BezeroaController::class, 'store'])->name('bezeroak.store');
Route::post('/bezeroak/{bezeroa}/berriz-saiatu', [BezeroaController::class, 'berrizSaiatu'])->name('bezeroak.berriz-saiatu');
```

### 5. `resources/views/bezeroak/index.blade.php`

Botoia formulario bat da (`POST` + `@csrf`), ez esteka bat: egoera aldatzen duen ekintza da.

```blade
@extends('layouts.app')

@section('izenburua', 'Bezeroak')

@section('edukia')
    @if (session('errorea'))
        <p class="errorea">{{ session('errorea') }}</p>
    @endif

    <p><a href="{{ route('bezeroak.create') }}">+ Bezero berria</a></p>

    <table>
        <thead>
            <tr>
                <th>Izena</th>
                <th>Emaila</th>
                <th>Egoera</th>
                <th>Odoo id</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($bezeroak as $bezeroa)
                <tr>
                    <td>{{ $bezeroa->izena }}</td>
                    <td>{{ $bezeroa->emaila }}</td>
                    <td class="egoera-{{ $bezeroa->egoera }}">{{ $bezeroa->egoera }}</td>
                    <td>{{ $bezeroa->odoo_id ?? '—' }}</td>
                    <td>
                        {{-- Botoia huts egoeran dauden bezeroetan bakarrik --}}
                        @if ($bezeroa->egoera === \App\Models\Bezeroa::HUTS)
                            <form method="POST" action="{{ route('bezeroak.berriz-saiatu', $bezeroa) }}">
                                @csrf
                                <button type="submit">Berriz saiatu</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5">Ez dago bezerorik.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
```

### 6. `tests/Feature/SortuPartnerOdoonTest.php`

Job-a **zuzenean** exekutatzen da: `(new SortuPartnerOdoon($bezeroa))->handle(app(OdooClient::class))`.
Ilararik gabe, worker-ik gabe: `handle()` metodo arrunt bat da. `failed()` ere zuzenean deitzen da.

`Http::fake()`-n URL bakoitzari bere erantzuna: `search_read`-ek `[]` (ez dago) edo `[['id' => 7]]`
(badago), eta `create`-k `[42]`.

```php
<?php

namespace Tests\Feature;

use App\Jobs\SortuPartnerOdoon;
use App\Models\Bezeroa;
use App\Services\Odoo\OdooClient;
use App\Services\Odoo\OdooException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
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
}
```

### 7. `tests/Feature/BezeroakZerrendaTest.php` (osorik)

```php
<?php

namespace Tests\Feature;

use App\Models\Bezeroa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// GET /bezeroak: bezero lokalen zerrenda. Odoo-ri ez zaio deitzen.
class BezeroakZerrendaTest extends TestCase
{
    use RefreshDatabase;

    public function test_zerrendak_bezeroak_eta_beren_egoera_erakusten_ditu(): void
    {
        // Prestatu
        Bezeroa::factory()->create(['izena' => 'Ane', 'egoera' => Bezeroa::ZAIN, 'odoo_id' => null]);
        Bezeroa::factory()->create(['izena' => 'Iker', 'egoera' => Bezeroa::BAIEZTATUA, 'odoo_id' => 42]);

        // Egin
        $erantzuna = $this->get('/bezeroak');

        // Egiaztatu
        $erantzuna->assertStatus(200);
        $erantzuna->assertSee('Ane');
        $erantzuna->assertSee('Iker');
        $erantzuna->assertSee('egoera-zain');
        $erantzuna->assertSee('egoera-baieztatua');
        $erantzuna->assertSee('42');
    }

    public function test_berriz_saiatu_botoia_huts_egoeran_dauden_bezeroetan_bakarrik_agertzen_da(): void
    {
        // Prestatu
        Bezeroa::factory()->create(['egoera' => Bezeroa::BAIEZTATUA]);
        $hutsa = Bezeroa::factory()->create(['egoera' => Bezeroa::HUTS, 'odoo_id' => null]);

        // Egin
        $erantzuna = $this->get('/bezeroak');

        // Egiaztatu: botoi bakarra, huts dagoen bezeroarena
        $erantzuna->assertSee(route('bezeroak.berriz-saiatu', $hutsa));
        $this->assertSame(1, substr_count($erantzuna->getContent(), 'Berriz saiatu'));
    }
}
```

## Testak: bakoitzak zer frogatzen duen

| Testa | Frogatzen duena |
|---|---|
| `odoo_k_id_bat_itzultzen_badu_...` | bide ona: `create` datu zuzenekin, `odoo_id` + `baieztatua` |
| `odoo_n_email_hori_badago_...` | idenpotentzia: `search_read` email-ez, **ez** `create`, id-a gorde |
| `odoo_id_badu_jada_...` | ez zaio Odoo-ri deitzen (ez bilaketa, ez sortu) |
| `odoo_erorita_badago_salbuespena_...` | `OdooException` ez da isilik harrapatzen |
| `failed_ek_bezeroa_huts_...` | `failed()` → `huts` |
| `berriz_saiatu_huts_dagoen_...` | `huts` → `zain` + `Queue::assertPushed` (bezero zuzenarekin) |
| `berriz_saiatu_baieztatua_...` | `baieztatua` → ez da ezer bidaltzen, egoera ez da aldatzen |
| `berriz_saiatu_botoia_huts_...` | botoia `huts` egoerakoetan bakarrik |

```
$ php artisan test
  Tests:    31 passed (82 assertions)
```

## Egiaztapena

```
$ docker compose --profile queue up -d queue        # komando berriarekin eta restart-arekin

# 1) Worker-a berrabiarazi beharra: .env-n gaki okerra, queue:restart GABE
$ sed -i 's/^ODOO_API_KEY=.*/ODOO_API_KEY=gaki-okerra-proba/' .env
POST /bezeroak "Ane Restart Gabe"
  14:53:45 App\Jobs\SortuPartnerOdoon 5 database default  101.95ms 32MB DONE
bezeroak: Ane Restart Gabe · baieztatua · 53     ← worker-ak gako ZAHARRA du oraindik memorian!

# 2) queue:restart → orain bai, gaki okerra
$ php artisan queue:restart
   INFO  Broadcasting queue restart signal.
  14:53:57 Worker STOPPED Received restart signal      (Docker-ek berriro abiarazten du)
POST /bezeroak "Koldo Gakoa"  (15:54:00 tokiko ordua = 14:54:00 UTC)
  14:54:01 App\Jobs\SortuPartnerOdoon 6 database default  64.08ms 32MB FAIL    ← 1. saiakera
  14:54:13 App\Jobs\SortuPartnerOdoon 7 database default  19.95ms 32MB FAIL    ← +10 s (eta worker-aren begizta)
  14:54:43 App\Jobs\SortuPartnerOdoon 8 database default  30.22ms 32MB FAIL    ← +30 s → failed()
bezeroak: 5 · Koldo Gakoa · huts · NULL        (zerrendan: "Berriz saiatu" botoia)

storage/logs/laravel.log:
[2026-12-10 14:54:01] local.ERROR: Invalid apikey {"exception":"[object] (App\\Services\\Odoo\\OdooException(code: 401) ...
[2026-12-10 14:54:13] local.ERROR: Invalid apikey {"exception": ...
[2026-12-10 14:54:43] local.ERROR: Ezin izan da bezeroa Odoo-n sortu {"bezeroa_id":5,"errorea":"Invalid apikey"}
[2026-12-10 14:54:43] local.ERROR: Invalid apikey {"exception": ...

$ php artisan queue:failed
  2026-12-10 14:54:43 7324d405-a090-44fc-a59f-c9099d5b8692  database@default App\Jobs\SortuPartnerOdoon

# 3) Gakoa zuzendu + queue:restart + "Berriz saiatu"
$ php artisan queue:restart
POST /bezeroak/5/berriz-saiatu → 302 /bezeroak  "Koldo Gakoa bezeroa berriro bidaltzen ari gara Odoo-ra."
  14:55:16 App\Jobs\SortuPartnerOdoon 9 database default ... RUNNING
  14:55:17 App\Jobs\SortuPartnerOdoon 9 database default  160.34ms 32MB DONE
bezeroak: 5 · Koldo Gakoa · baieztatua · 54

$ php artisan queue:flush
   INFO  All failed jobs deleted successfully.

# 4) Idenpotentzia: partner-a Odoo-n aurretik sortuta (galdutako erantzuna simulatuz)
curl .../res.partner/create {"name":"Leire (galdutako erantzuna)","email":"leire.idenp@antzokia.eus"} → [55]
POST /bezeroak "Leire Idenp" / leire.idenp@antzokia.eus
  14:55:29 App\Jobs\SortuPartnerOdoon 10 database default  27.08ms 32MB DONE
bezeroak: Leire Idenp · baieztatua · 55
Odoo search_read email=leire.idenp@... → [{"id": 55, "name": "Leire (galdutako erantzuna)"}]   ← bakarra, ez bikoiztua
```

**Denborak**: zehaztapenak "~100 s" zioen, baina `$tries = 3`-rekin bi itxaronaldi bakarrik daude
(10 + 30): **~42 s** guztira. 100 s ikusi nahi izanez gero: `$tries = 4` (10 + 30 + 60).

### Komandoak

| Komandoa | Zer egiten du |
|---|---|
| `queue:failed` | `failed_jobs`-eko Job-ak zerrendatu (uuid-arekin) |
| `queue:retry all` (edo `<uuid>`) | huts egindako Job-ak ilarara itzuli. **Kontuz**: ez du bezeroa `zain` jartzen; arrakasta badu, `handle()`-k `baieztatua` jarriko du |
| `queue:flush` | `failed_jobs` hustu |
| `queue:restart` | worker-ei "bukatu uneko Job-a eta gelditu" seinalea (cache-aren bidez). Docker/Supervisor-ek berriro abiarazten du, **kode berriarekin** |

"Berriz saiatu" botoiak Job **berri** bat bidaltzen du; zaharra `failed_jobs`-en geratzen da
(`queue:flush`-ekin garbitu).

## Arazoak eta ikasleen akats posibleak

- **Kodea edo `.env` aldatu eta worker-ak ez du ikusten** → `queue:restart`. Klaseko akatsik ohikoena.
- **`queue:restart` eta `queue` edukiontzia itzalita** → `restart: unless-stopped` falta da (edo
  `docker compose up -d` ez da exekutatu `docker-compose.yml` aldatu ondoren).
- **`failed()` saiakera bakoitzean deitzen dela pentsatzea** → ez, behin, azkenean.
- **`$tries` Job-ean eta `--tries` komandoan biak** → Job-ekoak irabazten du; nahasgarria.
- **`failed()`-en `Throwable` inportatu gabe** (`use Throwable;`) → `App\Jobs\Throwable` bilatzen du:
  "Declaration must be compatible". Edo `\Throwable` idatzi.
- **Idenpotentziaren bilaketa `create` ondoren jartzea** → ez du ezer babesten.
- **Email-ez bilatzea ez da perfektua**: Odoo-n email bera duten bi partner egon daitezke (adib.
  enpresa eta kontaktua). `limit 1`-ekin lehena hartzen dugu; klaserako nahikoa.
- **Botoia esteka gisa (`<a href>`)** → GET da, eta ibilbidea POST → 405 Method Not Allowed.
