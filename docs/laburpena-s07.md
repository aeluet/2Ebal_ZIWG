# S07 laburpena: bezeroa orain gorde, Odoo-ra gero bidali (ilara)

Tag-a: `s07-amaiera` (3h saioa).

Helburua: 1. asteko "mina" konpontzea. S3n kontrolatzaileak Odoo-ri **sinkronoan** deitzen zion:
Odoo erorita bazegoen, bezeroa galdu egiten zen eta erabiltzaileak formularioa berriro bete behar zuen.
Orain bezeroa **berehala** gordetzen da lokalean (`zain` egoeran) eta Odoo-ra bidaltzeko lana
**ilaran** uzten da (`SortuPartnerOdoon` Job-a). Worker batek egingo du, atzeko planoan.

```
Lehen (S3):  formularioa → Odoo (itxaron...) → lokalean gorde → erantzuna
Orain (S7):  formularioa → lokalean gorde (zain) → Job-a ilaran → erantzuna   (berehala)
                                                     ↓
                                   worker-a: Odoo-n sortu → odoo_id + baieztatua
```

## Sortutako / aldatutako fitxategiak

| Fitxategia | Egoera |
|---|---|
| `database/migrations/2026_12_10_144759_add_egoera_to_bezeroak_table.php` | berria (`make:migration`) |
| `app/Models/Bezeroa.php` | aldatua (konstanteak, `egoera` `$fillable`-n) |
| `app/Jobs/SortuPartnerOdoon.php` | berria (`make:job`) |
| `app/Http/Controllers/BezeroaController.php` | aldatua (`index` berria, `store` berregituratua) |
| `routes/web.php` | aldatua (`GET /bezeroak`) |
| `resources/views/bezeroak/index.blade.php` | berria |
| `resources/views/layouts/app.blade.php` | aldatua (menuko esteka, egoeren koloreak) |
| `resources/views/bezeroak/create.blade.php` | aldatua (`session('errorea')` blokea kenduta) |
| `database/factories/BezeroaFactory.php` | aldatua (`egoera`) |
| `tests/Feature/BezeroaSortuTest.php` | berridatzia (`Queue::fake()`) |
| `tests/Feature/BezeroakZerrendaTest.php` | berria (`make:test`) |
| `README.md` | aldatua ("Ilara (queue)" atala) |

```bash
docker compose exec app php artisan make:migration add_egoera_to_bezeroak_table
docker compose exec app php artisan make:job SortuPartnerOdoon
docker compose exec app php artisan migrate
docker compose exec app php artisan make:test BezeroakZerrendaTest
```

## Kodea (live-coding ordenan)

### 1. Migrazioa: `add_egoera_to_bezeroak_table`

`Schema::table` (ez `create`): lehendik dagoen taula bat aldatzen dugu. **Ez `enum`**: SQLite-k
(testak) eta MySQL-k desberdin tratatzen dute; string arrunta + modeloko konstanteak nahikoa.
Lehenetsia `zain`: lehendik dauden errenkadek ere balio bat izango dute.

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bezeroak', function (Blueprint $table) {
            // zain / baieztatua / huts. String arrunta (ez enum): MySQL-en eta SQLite-n berdin dabil.
            $table->string('egoera')->default('zain')->after('odoo_id');
        });
    }

    public function down(): void
    {
        Schema::table('bezeroak', function (Blueprint $table) {
            $table->dropColumn('egoera');
        });
    }
};
```

### 2. `app/Models/Bezeroa.php`

Konstanteak: `'zain'` idatzi beharrean `Bezeroa::ZAIN`. Akats-idazketa bat (`'zian'`) PHP-k ez du
harrapatuko; `Bezeroa::ZIAN` bai (errorea).

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Bezeroa extends Model
{
    // Bezeroa::factory() erabili ahal izateko (BezeroaFactory).
    use HasFactory;

    // egoera zutabearen balio posibleak.
    const ZAIN = 'zain';             // gorde da, Odoo-ra bidaltzeko zain
    const BAIEZTATUA = 'baieztatua'; // Odoo-n sortuta, odoo_id-arekin
    const HUTS = 'huts';             // saiakera guztiek huts egin dute

    // Laravel-ek "bezeroas" asmatuko luke; taularen izena guk esaten diogu.
    protected $table = 'bezeroak';

    protected $fillable = ['izena', 'emaila', 'telefonoa', 'odoo_id', 'egoera'];
}
```

### 3. `app/Jobs/SortuPartnerOdoon.php`

- `ShouldQueue`: `dispatch()` egitean ez da exekutatzen, ilaran gordetzen da.
- `use Queueable;` (Laravel 11+): `Dispatchable`, `InteractsWithQueue`, `Queueable` eta
  **`SerializesModels`** batera dakartza.
- **Modeloa pasatzen zaio, ez array bat.** `SerializesModels`-i esker ilaran **id-a bakarrik**
  gordetzen da (ikus behean `jobs` taulako payload-a). Job-a exekutatzean bezeroa datu-basetik
  **berriro kargatzen da**: Job-a ilaran zain dagoen bitartean bezeroa aldatzen bada, Job-ak datu
  freskoak ikusiko ditu.
- `handle(OdooClient $odoo)`: Laravel-ek injektatzen du `OdooClient` (kontrolatzaileetan bezala).
- `odoo_id` badu → ezer ez (idenpotentzia oinarrizkoa: bi aldiz exekutatuta ere, ez du bikoizten).
- **`OdooException` ez da harrapatzen**: salbuespena worker-era iristen bada, Job-ak huts egin du eta
  ilarak berriro saiatuko du. Harrapatuz gero, ilararentzat "ondo joan da" litzateke.

```php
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
```

### 4. `app/Http/Controllers/BezeroaController.php`

**Kontrolatzailea meheagoa da**: `OdooClient` eta `try/catch` desagertu dira. Kontrolatzaileak ez daki
Odoo existitzen denik ere: gorde, ilaran utzi eta erantzun. `updateOrCreate` ere ez da behar
(`unique` balidazioak bikoizketa saihesten du).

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
}
```

### 5. `routes/web.php`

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
```

### 6. `resources/views/bezeroak/index.blade.php`

Egoera bakoitzak bere CSS klasea du: `egoera-zain`, `egoera-baieztatua`, `egoera-huts`.

```blade
@extends('layouts.app')

@section('izenburua', 'Bezeroak')

@section('edukia')
    <p><a href="{{ route('bezeroak.create') }}">+ Bezero berria</a></p>

    <table>
        <thead>
            <tr>
                <th>Izena</th>
                <th>Emaila</th>
                <th>Egoera</th>
                <th>Odoo id</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($bezeroak as $bezeroa)
                <tr>
                    <td>{{ $bezeroa->izena }}</td>
                    <td>{{ $bezeroa->emaila }}</td>
                    <td class="egoera-{{ $bezeroa->egoera }}">{{ $bezeroa->egoera }}</td>
                    <td>{{ $bezeroa->odoo_id ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="4">Ez dago bezerorik.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
```

### 7. `resources/views/layouts/app.blade.php` (osorik)

```blade
<!DOCTYPE html>
<html lang="eu">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('izenburua') · Bergarako Antzokia</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 960px; margin: 0 auto; padding: 1rem; color: #222; }
        nav a { margin-right: 1rem; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: .4rem; border-bottom: 1px solid #ddd; }
        .errorea { background: #fde8e8; border: 1px solid #e0a0a0; padding: .75rem; border-radius: 4px; }
        .arrakasta { background: #e6f6e6; border: 1px solid #9c9; padding: .75rem; border-radius: 4px; }
        .eremu-errorea { color: #b00; font-size: .9rem; }
        /* Bezeroaren egoera: zain (laranja), baieztatua (berdea), huts (gorria) */
        .egoera-zain { color: #b36b00; font-weight: bold; }
        .egoera-baieztatua { color: #1a7f1a; font-weight: bold; }
        .egoera-huts { color: #b00; font-weight: bold; }
    </style>
</head>
<body>
    <nav>
        <a href="/">Hasiera</a>
        <a href="{{ route('partnerrak.index') }}">Partner-ak</a>
        <a href="{{ route('bezeroak.index') }}">Bezeroak</a>
        <a href="{{ route('bezeroak.create') }}">Bezero berria</a>
    </nav>

    <h1>@yield('izenburua')</h1>

    @if (session('arrakasta'))
        <p class="arrakasta">{{ session('arrakasta') }}</p>
    @endif

    @yield('edukia')
</body>
</html>
```

### 8. `resources/views/bezeroak/create.blade.php` (osorik)

`session('errorea')` blokea kendu da: kontrolatzaileak ez du gehiago Odoo-ren errorerik ezagutzen.

```blade
@extends('layouts.app')

@section('izenburua', 'Bezero berria')

@section('edukia')
    <form method="POST" action="{{ route('bezeroak.store') }}">
        @csrf

        <p>
            <label for="izena">Izena</label><br>
            <input type="text" id="izena" name="izena" value="{{ old('izena') }}">
            @error('izena') <br><span class="eremu-errorea">{{ $message }}</span> @enderror
        </p>

        <p>
            <label for="emaila">Emaila</label><br>
            <input type="email" id="emaila" name="emaila" value="{{ old('emaila') }}">
            @error('emaila') <br><span class="eremu-errorea">{{ $message }}</span> @enderror
        </p>

        <p>
            <label for="telefonoa">Telefonoa (aukerakoa)</label><br>
            <input type="text" id="telefonoa" name="telefonoa" value="{{ old('telefonoa') }}">
            @error('telefonoa') <br><span class="eremu-errorea">{{ $message }}</span> @enderror
        </p>

        <button type="submit">Gorde</button>
    </form>
@endsection
```

### 9. `database/factories/BezeroaFactory.php`

Factory-ak `odoo_id` sortzen du; koherentea izateko, `baieztatua` egoeran.

```php
<?php

namespace Database\Factories;

use App\Models\Bezeroa;
use Illuminate\Database\Eloquent\Factories\Factory;

// Bezero faltsuen fabrika, testetarako: Bezeroa::factory()->create().
class BezeroaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'izena' => fake()->name(),
            'emaila' => fake()->unique()->safeEmail(),
            'telefonoa' => fake()->phoneNumber(),
            'odoo_id' => fake()->unique()->numberBetween(1, 100000),
            'egoera' => Bezeroa::BAIEZTATUA, // odoo_id badu, Odoo-k baieztatu du
        ];
    }
}
```

## Testak: portaera aldatu da → testak gorri

Kodea aldatu ondoren, testak **aldatu aurretik** exekutatu (`php artisan test`). Irteera hitzez hitz:

```
   FAIL  Tests\Feature\BezeroaSortuTest
  ⨯ datu onekin bezeroa odoo n eta lokalean sortzen da                   0.15s
  ✓ telefonorik gabe odoo ri false bidaltzen zaio eta lokalean null      0.01s
  ✓ izenik gabe balidazio errorea eta odoo ri ez zaio deitzen            0.01s
  ✓ email okerrarekin balidazio errorea eta odoo ri ez zaio deitzen      0.01s
  ✓ email bikoiztuarekin balidazio errorea eta odoo ri ez zaio deitzen   0.01s
  ⨯ odoo erorita badago ez da bezerorik gordetzen                        1.10s
  ...
  ────────────────────────────────────────────────────────────────────────────
   FAILED  Tests\Feature\BezeroaSortuTest > datu onekin bezeroa odoo n eta l…
  Failed asserting that two strings are equal.
  -'http://localhost:8000/partnerrak'
  +'http://localhost:8000/bezeroak'

  at tests/Feature/BezeroaSortuTest.php:47
     43▕             'odoo_id' => 42,
     44▕         ]);
     45▕
     46▕         // Egiaztatu: birbideratu, mezu berdearekin?
  ➜  47▕         $erantzuna->assertRedirect(route('partnerrak.index'));
     48▕         $erantzuna->assertSessionHas('arrakasta');
     49▕     }

  ────────────────────────────────────────────────────────────────────────────
   FAILED  Tests\Feature\BezeroaSortuTest > odoo erorita badago ez da bezero…
  Failed asserting that table [bezeroak] matches expected entries count of 0. Entries found: 1.

  at tests/Feature/BezeroaSortuTest.php:142
    141▕         // Egiaztatu: ezer ez da gorde, mezu gorria eta datuak mantenduta
  ➜ 142▕         $this->assertDatabaseCount('bezeroak', 0);
    143▕         $erantzuna->assertRedirect(route('bezeroak.create'));
    144▕         $erantzuna->assertSessionHas('errorea');

  Tests:    2 failed, 20 passed (51 assertions)
```

**Galdera ikasleentzat: zergatik pasatzen dira oraindik "telefonorik gabe ... false bidaltzen zaio"
eta lehen testaren `odoo_id => 42`?** `phpunit.xml`-n `QUEUE_CONNECTION=sync` dago: `sync` driver-arekin
`dispatch()`-ek Job-a **berehala, eskaeraren barruan** exekutatzen du. Beraz testetan Odoo faltsuari
deitzen zaio oraindik, eta lehen testa birbideraketan bakarrik apurtzen da. Bigarren testean Job-ak
salbuespena jaurtitzen du eskaeraren barruan (500), baina bezeroa **jada gordeta** zegoen.

Hori ez da nahi duguna kontrolatzailearen testetan: kontrolatzailearen ardura "gorde eta ilaran utzi"
da, ez Odoo-ri deitzea. Konponbidea: **`Queue::fake()`**. Job-ak ez dira exekutatzen; gorde egiten
dira, eta `Queue::assertPushed()`-ekin galdetu daiteke. Job-a bera s08-n testatuko dugu, bere aldetik.

### 10. `tests/Feature/BezeroaSortuTest.php` (berridatzia)

- Bide ona: bezeroa `zain` DB-an, `odoo_id` null, `Queue::assertPushed(...)` (closure-arekin, Job-ak
  bezero zuzena daramala egiaztatzeko) eta `Http::assertNothingSent()`.
- Balidazio-testak bere horretan, `Queue::assertNothingPushed()` gehituta.
- `test_odoo_erorita_badago_ez_da_bezerorik_gordetzen` → **`test_odoo_erorita_badago_ere_bezeroa_zain_gordetzen_da`**.
  Testak alderantzizkoa frogatzen du orain: Odoo erorita egonda ere bezeroa **gordetzen da**.
  Hau da 1. asteko "minaren" konponbidea: erabiltzaileak ez du ezer galtzen, eta Odoo itzultzen
  denean worker-ak bidaliko du. Odoo erorita egotea ez da gehiago kontrolatzailearen arazoa.

```php
<?php

namespace Tests\Feature;

use App\Jobs\SortuPartnerOdoon;
use App\Models\Bezeroa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// POST /bezeroak: bide ona eta bide txarrak.
// 3. astetik aurrera kontrolatzaileak ez dio Odoo-ri deitzen: bezeroa gorde eta Job bat ilaran uzten du.
// Queue::fake(): Job-ak ez dira exekutatzen, gorde egiten dira, "bidali al da?" galdetu ahal izateko.
// CSRF tokena ez da behar: Laravel-ek automatikoki desaktibatzen du testetan.
class BezeroaSortuTest extends TestCase
{
    use RefreshDatabase;

    public function test_datu_onekin_bezeroa_zain_gordetzen_da_eta_job_a_ilaran_uzten_da(): void
    {
        // Prestatu
        Queue::fake();
        Http::fake();

        // Egin
        $erantzuna = $this->post('/bezeroak', [
            'izena' => 'Ane',
            'emaila' => 'ane@antzokia.eus',
            'telefonoa' => '943000111',
        ]);

        // Egiaztatu: lokalean gorde da, "zain" egoeran eta odoo_id-rik gabe
        $this->assertDatabaseHas('bezeroak', [
            'izena' => 'Ane',
            'emaila' => 'ane@antzokia.eus',
            'telefonoa' => '943000111',
            'egoera' => Bezeroa::ZAIN,
            'odoo_id' => null,
        ]);

        // Egiaztatu: Job-a ilaran dago, bezero honekin; Odoo-ri ez zaio deitu
        Queue::assertPushed(SortuPartnerOdoon::class, function (SortuPartnerOdoon $job) {
            return $job->bezeroa->emaila === 'ane@antzokia.eus';
        });
        Http::assertNothingSent();

        // Egiaztatu: bezeroen zerrendara birbideratu, mezu berdearekin
        $erantzuna->assertRedirect(route('bezeroak.index'));
        $erantzuna->assertSessionHas('arrakasta', 'Ane bezeroa gorde da. Odoo-ra bidaltzen ari gara.');
    }

    public function test_telefonorik_gabe_lokalean_null_gordetzen_da(): void
    {
        // Prestatu
        Queue::fake();

        // Egin
        $this->post('/bezeroak', [
            'izena' => 'Iker',
            'emaila' => 'iker@antzokia.eus',
            'telefonoa' => '',
        ]);

        // Egiaztatu
        $this->assertDatabaseHas('bezeroak', [
            'emaila' => 'iker@antzokia.eus',
            'telefonoa' => null,
            'egoera' => Bezeroa::ZAIN,
        ]);
    }

    public function test_izenik_gabe_balidazio_errorea_eta_ez_da_job_ik_bidaltzen(): void
    {
        // Prestatu
        Queue::fake();
        Http::fake();

        // Egin
        $erantzuna = $this->post('/bezeroak', [
            'izena' => '',
            'emaila' => 'ane@antzokia.eus',
        ]);

        // Egiaztatu
        $erantzuna->assertSessionHasErrors('izena');
        Queue::assertNothingPushed();
        Http::assertNothingSent();
        $this->assertDatabaseCount('bezeroak', 0);
    }

    public function test_email_okerrarekin_balidazio_errorea_eta_ez_da_job_ik_bidaltzen(): void
    {
        // Prestatu
        Queue::fake();
        Http::fake();

        // Egin
        $erantzuna = $this->post('/bezeroak', [
            'izena' => 'Ane',
            'emaila' => 'ez-da-emaila',
        ]);

        // Egiaztatu
        $erantzuna->assertSessionHasErrors('emaila');
        Queue::assertNothingPushed();
        Http::assertNothingSent();
        $this->assertDatabaseCount('bezeroak', 0);
    }

    public function test_email_bikoiztuarekin_balidazio_errorea_eta_ez_da_job_ik_bidaltzen(): void
    {
        // Prestatu: email hori duen bezero bat badago jada
        Queue::fake();
        Http::fake();
        Bezeroa::factory()->create(['emaila' => 'ane@antzokia.eus']);

        // Egin
        $erantzuna = $this->post('/bezeroak', [
            'izena' => 'Ane Bikoiztua',
            'emaila' => 'ane@antzokia.eus',
        ]);

        // Egiaztatu: errorea, ez da Job-ik bidali eta bezero bakarra dago oraindik
        $erantzuna->assertSessionHasErrors('emaila');
        Queue::assertNothingPushed();
        Http::assertNothingSent();
        $this->assertDatabaseCount('bezeroak', 1);
    }

    public function test_odoo_erorita_badago_ere_bezeroa_zain_gordetzen_da(): void
    {
        // Prestatu: Odoo erorita. Kontrolatzaileak ez dio deitzen, beraz ez dio axola.
        Queue::fake();
        Http::fake([
            'odoo.test/*' => Http::failedConnection(),
        ]);

        // Egin
        $erantzuna = $this->post('/bezeroak', [
            'izena' => 'Ane',
            'emaila' => 'ane@antzokia.eus',
        ]);

        // Egiaztatu: 1. astean ez zen ezer gordetzen; orain bezeroa ez da galtzen
        $this->assertDatabaseHas('bezeroak', [
            'emaila' => 'ane@antzokia.eus',
            'egoera' => Bezeroa::ZAIN,
        ]);
        Queue::assertPushed(SortuPartnerOdoon::class);
        Http::assertNothingSent();
        $erantzuna->assertRedirect(route('bezeroak.index'));
    }
}
```

### 11. `tests/Feature/BezeroakZerrendaTest.php`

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
}
```

```
$ php artisan test
  ...
  Tests:    23 passed (65 assertions)
```

## Ilarako worker-a (docker)

```bash
docker compose --profile queue up -d
docker compose logs -f queue
```

`docker-compose.yml`-ko `queue` zerbitzua: `php artisan queue:work --tries=3 --backoff=10`
(s00-tik dago horrela). S8an saiakerak eta itxaronaldiak **Job-era** mugituko ditugu eta komandoa
sinplifikatu.

## Egiaztapena

Formularioa curl bidez bidalita (saio-cookie + `_token`), nabigatzaile batek bezala.

```
$ php artisan migrate
  2026_12_10_144759_add_egoera_to_bezeroak_table ............... DONE

# 1) queue piztuta, Odoo itzalita
$ docker compose --profile queue up -d queue
$ docker compose stop odoo
15:49:51  POST /bezeroak "Miren Proba" → HTTP 302 → /bezeroak (0,15 s)   ← berehala!
/bezeroak: Miren Proba · miren.proba@antzokia.eus · zain (laranja) · —

$ docker compose start odoo
$ docker compose logs queue
  14:49:53 App\Jobs\SortuPartnerOdoon ..................... RUNNING
  14:49:54 App\Jobs\SortuPartnerOdoon ............... 300.14ms FAIL    ← Odoo oraindik abiatzen
  14:50:06 App\Jobs\SortuPartnerOdoon ..................... RUNNING    ← 10 s geroago (--backoff=10)
  14:50:06 App\Jobs\SortuPartnerOdoon ............... 184.45ms DONE
/bezeroak: Miren Proba · baieztatua (berdea) · 50
Odoo: [{"id": 50, "name": "Miren Proba", "email": "miren.proba@antzokia.eus", "phone": "943111222"}]

# 2) queue itzalita
$ docker compose stop queue
POST /bezeroak "Jon Ilaran" → 302
jobs:     id=3  queue=default  attempts=0  App\Jobs\SortuPartnerOdoon
bezeroak: Jon Ilaran · zain · NULL
$ docker compose --profile queue start queue
  14:50:49 App\Jobs\SortuPartnerOdoon ................ 86.57ms DONE
jobs: 0     bezeroak: Jon Ilaran · baieztatua · 51
```

`jobs` taulan zer gordetzen den (`payload.data.command`), `SerializesModels`-en froga:

```
O:26:"App\Jobs\SortuPartnerOdoon":1:{s:7:"bezeroa";O:45:"Illuminate\Contracts\Database\ModelIdentifier":5:
  {s:5:"class";s:18:"App\Models\Bezeroa";s:2:"id";i:3;s:9:"relations";a:0:{}s:10:"connection";s:5:"mysql";...}}
```

Bezeroaren izena eta emaila **ez** daude ilaran: `class` + `id` bakarrik (`ModelIdentifier`).

`php artisan test` → 23 passed.

## Arazoak eta ikasleen akats posibleak

- **Worker-a ez dago piztuta** → bezeroak `zain` geratzen dira betiko, errorerik gabe. Lehen galdera
  beti: `docker compose ps` (ageri da `queue`?). `--profile queue` gabe ez da abiatzen.
- **`QUEUE_CONNECTION=sync` `.env`-n** → dena dabil, baina sinkronoan (Odoo erorita → 500). Garapenean
  `database`; testetan `sync` + `Queue::fake()`.
- **Kodea aldatu eta worker-ak ez du aldaketa ikusten**: worker-a prozesu luze bat da, kodea memorian
  du. `docker compose restart queue` (edo s08ko `queue:restart`).
- **Job-ean `OdooException` harrapatzea** → Job-a "DONE" agertzen da, bezeroa `zain` betiko, eta
  ez da berriro saiatzen.
- **`ShouldQueue` ahaztea** → Job-a sinkronoan exekutatzen da (`dispatch()`-en barruan), ilararik gabe.
- **Modeloa ezabatuta Job-a exekutatu aurretik** → `ModelNotFoundException` (SerializesModels-ek
  berriro kargatzean). Gure kasuan ez da gertatzen (ez dago ezabatzeko aukerarik).
- **`Queue::fake()` ahaztea kontrolatzailearen testean** → `sync` driver-ak Job-a exekutatzen du eta
  Odoo faltsuari deitzen dio; `preventStrayRequests()`-ek geldituko du `Http::fake` ez badago.
- **Migrazioa ahaztea** → "Unknown column 'egoera'". `php artisan migrate`.
