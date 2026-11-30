# S06 laburpena: TDD, partner-ak izenez bilatu

Tag-a: `s06-amaiera` (2h saioa).

Helburua: funtzionalitate berri bat **testetik abiatuta** eraiki (TDD: gorria → berdea → txukundu).
Eskakizuna: `/partnerrak?bilatu=acme` → Odoo-ri `[['name', 'ilike', 'acme']]` domeinua bidali.
Bilatu gabe edo hutsik → domeinu hutsa (orain arte bezala, partner guztiak). Orrian bilaketa-formulario
bat (`GET`), idatzitako testua inputean mantenduta.

Iragazkia **Odoo-k** egiten du, ez guk: guk domeinu egokia bidaltzen diogu. `ilike` benetako Odoo-n
egiaztatuta: `searchRead('res.partner', [['name','ilike','acme']], ['name'])` →
`[{"id":9,"name":"Acme Corporation"}]` (domeinu hutsarekin, 44 partner).

## Sortutako / aldatutako fitxategiak

| Fitxategia | Egoera |
|---|---|
| `tests/Feature/PartnerrakBilatuTest.php` | berria (`make:test`), 4 test, banan-banan |
| `app/Http/Controllers/OdooPartnerController.php` | aldatua (`Request`, `bilaketaDomeinua()`, `bilatu` bistara) |
| `resources/views/partnerrak/index.blade.php` | aldatua (bilaketa-formularioa) |

```bash
docker compose exec app php artisan make:test PartnerrakBilatuTest
```

## TDD prozesua commit-etan

Commit bakoitza urrats bat da; irakasleak `git checkout <commit>` egin dezake urrats bakoitza erakusteko.

| Commit | Urratsa |
|---|---|
| `ecfb904` | s06 (1. gorria): ?bilatu=acme → izenaren iragazkia Odoo-ri (testa) |
| `a304e07` | s06 (1. berdea): bilatu parametroa → name ilike domeinua |
| `9334530` | s06 (2. berdea jada): bilatu gabe → domeinu hutsa (testa) |
| `49aa02e` | s06 (3. gorria): ?bilatu= hutsik → domeinu hutsa (testa) |
| `4fceb20` | s06 (3. berdea): has() → filled(): bilatu hutsik bada, iragazkirik ez |
| `dcb7b6b` | s06 (txukundu): domeinua eraikitzea bilaketaDomeinua() metodo pribatura |
| `f2bf42c` | s06 (4. gorria): bilaketa-inputak idatzitako testua mantentzen du (testa) |
| `7b99842` | s06 (4. berdea): bilaketa-formularioa (GET) partner-en orrian, testua mantenduta |
| (azkena) | `docs/laburpena-s06.md` (`s06-amaiera` tag-a) |

### 1. zikloa: `?bilatu=acme` → izenaren iragazkia

**Gorria.** Testa idatzi (kontrolatzailea ukitu gabe):

```php
<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// TDD: /partnerrak?bilatu=acme → Odoo-ri [['name', 'ilike', 'acme']] domeinua.
class PartnerrakBilatuTest extends TestCase
{
    public function test_bilatu_testuarekin_izenaren_iragazkia_bidaltzen_dio_odoo_ri(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        $this->get('/partnerrak?bilatu=acme');

        // Egiaztatu: Odoo-ri bidalitako domeinua
        [$eskaera] = Http::recorded()->first();
        $this->assertSame([['name', 'ilike', 'acme']], $eskaera['domain']);
    }
}
```

`Http::assertSent()`-en ordez, `Http::recorded()` + `assertSame()`: gorria denean PHPUnit-ek **zer
bidali den eta zer espero zen** erakusten du (`assertSent()`-ek "An expected request was not recorded"
bakarrik esaten du). TDD-n gorria ondo irakurtzea da gakoa.

Irteera gorria, hitzez hitz:

```
$ docker compose exec app php artisan test
...
   FAIL  Tests\Feature\PartnerrakBilatuTest
  ⨯ bilatu testuarekin izenaren iragazkia bidaltzen dio odoo ri          0.02s

...
   FAILED  Tests\Feature\PartnerrakBilatuTest > bilatu testuarekin izenaren…
  Failed asserting that two arrays are identical.
  -Array &0 [
  -    0 => Array &1 [
  -        0 => 'name',
  -        1 => 'ilike',
  -        2 => 'acme',
  -    ],
  -]
  +Array &0 []


  at tests/Feature/PartnerrakBilatuTest.php:23
     19▕         $this->get('/partnerrak?bilatu=acme');
     20▕
     21▕         // Egiaztatu: Odoo-ri bidalitako domeinua
     22▕         [$eskaera] = Http::recorded()->first();
  ➜  23▕         $this->assertSame([['name', 'ilike', 'acme']], $eskaera['domain']);
     24▕     }
     25▕ }
     26▕

  1   tests/Feature/PartnerrakBilatuTest.php:23


  Tests:    1 failed, 18 passed (53 assertions)
  Duration: 0.61s
```

Irakurketa: domeinu hutsa (`+Array &0 []`) bidali da, eta `['name', 'ilike', 'acme']` espero zen (`-`).

**Berdea.** Kode minimoa kontrolatzailean (`index()`-en hasieran):

```php
    public function index(Request $request, OdooClient $odoo): View
    {
        $domeinua = [];
        if ($request->has('bilatu')) {
            $domeinua = [['name', 'ilike', $request->query('bilatu')]];
        }

        try {
            $partnerrak = $odoo->searchRead('res.partner', $domeinua, ['name', 'email', 'phone']);
        ...
```

(`use Illuminate\Http\Request;` gehitu.)

```
$ docker compose exec app php artisan test
...
   PASS  Tests\Feature\PartnerrakBilatuTest
  ✓ bilatu testuarekin izenaren iragazkia bidaltzen dio odoo ri          0.01s
  Tests:    19 passed (53 assertions)
```

S05eko partner-en orriaren testek berde jarraitzen dute: ez dugu ezer apurtu.

### 2. testa: bilatu gabe → domeinu hutsa (berde jada)

```php
    public function test_bilatu_gabe_domeinu_hutsa_bidaltzen_dio_odoo_ri(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        $this->get('/partnerrak');

        // Egiaztatu: iragazkirik gabe, orain arte bezala
        [$eskaera] = Http::recorded()->first();
        $this->assertSame([], $eskaera['domain']);
    }
```

```
$ docker compose exec app php artisan test
...
   PASS  Tests\Feature\PartnerrakBilatuTest
  ✓ bilatu testuarekin izenaren iragazkia bidaltzen dio odoo ri          0.01s
  ✓ bilatu gabe domeinu hutsa bidaltzen dio odoo ri                      0.01s
  Tests:    20 passed (54 assertions)
```

**Zergatik dago berde lehen aldian?** 1. zikloko kode minimoak `if` bat behar izan du: `bilatu` ez
dagoenean, `$domeinua = []` geratzen da (lehen bezala). Hau da, 1. testa berde jartzeko idatzi genuen
kodeak kasu hau ere estaltzen du jada. Testa ez da alferrikakoa: portaera hori **dokumentatzen eta
babesten** du (bihar norbaitek `if`-a kentzen badu, gorri jarriko da).

Test berria lehen aldian berde dagoenez, **nahita apurtu** dugu ziurtatzeko benetan zerbait probatzen
duela (`if`-a kendu, beti iragazkia gehitu). Irteera:

```
   FAILED  Tests\Feature\PartnerrakBilatuTest > bilatu gabe domeinu hutsa bi…
  Failed asserting that two arrays are identical.
  -Array &0 []
  +Array &0 [
  +    0 => Array &1 [
  +        0 => 'name',
  +        1 => 'ilike',
  +        2 => null,
  +    ],
  +]


  at tests/Feature/PartnerrakBilatuTest.php:38
```

(Berriro jarri, eta berde. Aldaketa hau ez da commit-ean sartu.)

### 3. zikloa: `?bilatu=` hutsik → domeinu hutsa

**Gorria.** Formularioa ezer idatzi gabe bidaltzean, URLa `/partnerrak?bilatu=` da:

```php
    public function test_bilatu_hutsik_domeinu_hutsa_bidaltzen_dio_odoo_ri(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin: formularioa ezer idatzi gabe bidalita
        $this->get('/partnerrak?bilatu=');

        // Egiaztatu: bilatu gabe bezala
        [$eskaera] = Http::recorded()->first();
        $this->assertSame([], $eskaera['domain']);
    }
```

Irteera gorria, hitzez hitz:

```
$ docker compose exec app php artisan test
...
   FAIL  Tests\Feature\PartnerrakBilatuTest
  ✓ bilatu testuarekin izenaren iragazkia bidaltzen dio odoo ri          0.01s
  ✓ bilatu gabe domeinu hutsa bidaltzen dio odoo ri                      0.01s
  ⨯ bilatu hutsik domeinu hutsa bidaltzen dio odoo ri                    0.01s

...
   FAILED  Tests\Feature\PartnerrakBilatuTest > bilatu hutsik domeinu hutsa…
  Failed asserting that two arrays are identical.
  -Array &0 []
  +Array &0 [
  +    0 => Array &1 [
  +        0 => 'name',
  +        1 => 'ilike',
  +        2 => null,
  +    ],
  +]


  at tests/Feature/PartnerrakBilatuTest.php:53
     49▕         $this->get('/partnerrak?bilatu=');
     50▕
     51▕         // Egiaztatu: bilatu gabe bezala
     52▕         [$eskaera] = Http::recorded()->first();
  ➜  53▕         $this->assertSame([], $eskaera['domain']);
     54▕     }
     55▕ }
     56▕

  1   tests/Feature/PartnerrakBilatuTest.php:53


  Tests:    1 failed, 20 passed (55 assertions)
  Duration: 0.64s
```

Irakurketa: `has('bilatu')` egia da (parametroa URLan dago), baina balioa `null` da: Laravel-ek
(`ConvertEmptyStringsToNull` middleware-a) string hutsak `null` bihurtzen ditu, query-stringean ere.
Ondorioz `['name', 'ilike', null]` bidaltzen genion Odoo-ri.

**Berdea.** Aldaketa bakarra: `has()` → `filled()` (parametroa badago **eta** ez dago hutsik).

```php
        if ($request->filled('bilatu')) {
```

```
$ docker compose exec app php artisan test
...
   PASS  Tests\Feature\PartnerrakBilatuTest
  ✓ bilatu testuarekin izenaren iragazkia bidaltzen dio odoo ri          0.01s
  ✓ bilatu gabe domeinu hutsa bidaltzen dio odoo ri
  ✓ bilatu hutsik domeinu hutsa bidaltzen dio odoo ri
  Tests:    21 passed (55 assertions)
```

### Txukundu: domeinua eraikitzea metodo pribatu batera

Berdean gaude: orain kodea hobetu, funtzionalitaterik gehitu gabe. Domeinua eraikitzeko logika
`index()`-etik atera eta izena duen metodo pribatu txiki batera eraman (ez da klase berririk behar):

```php
    public function index(Request $request, OdooClient $odoo): View
    {
        $domeinua = $this->bilaketaDomeinua($request->query('bilatu'));
        ...
    }

    // Bilaketa-testutik Odoo-ren domeinua eraiki.
    // 'ilike': izenean testua duten partner-ak, maiuskulak/minuskulak berdin. Testurik ez → partner guztiak.
    private function bilaketaDomeinua(?string $bilatu): array
    {
        if (filled($bilatu)) {
            return [['name', 'ilike', $bilatu]];
        }

        return [];
    }
```

```
$ docker compose exec app php artisan test
...
   PASS  Tests\Feature\PartnerrakBilatuTest
  ✓ bilatu testuarekin izenaren iragazkia bidaltzen dio odoo ri          0.01s
  ✓ bilatu gabe domeinu hutsa bidaltzen dio odoo ri
  ✓ bilatu hutsik domeinu hutsa bidaltzen dio odoo ri
  Tests:    21 passed (55 assertions)
```

### 4. zikloa: inputak idatzitako testua mantentzen du

**Gorria.**

```php
    public function test_bilaketa_inputak_idatzitako_testua_mantentzen_du(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        $erantzuna = $this->get('/partnerrak?bilatu=acme');

        // Egiaztatu: formularioa orrian, eta inputean "acme" (false: HTMLa ihes egin gabe bilatu)
        $erantzuna->assertSee('name="bilatu"', false);
        $erantzuna->assertSee('value="acme"', false);
    }
```

Irteera gorria, hitzez hitz:

```
$ docker compose exec app php artisan test
...
   FAIL  Tests\Feature\PartnerrakBilatuTest
  ✓ bilatu testuarekin izenaren iragazkia bidaltzen dio odoo ri          0.01s
  ✓ bilatu gabe domeinu hutsa bidaltzen dio odoo ri                      0.01s
  ✓ bilatu hutsik domeinu hutsa bidaltzen dio odoo ri
  ⨯ bilaketa inputak idatzitako testua mantentzen du                     0.01s

...
   FAILED  Tests\Feature\PartnerrakBilatuTest > bilaketa inputak idatzitako…
  Expected: <!DOCTYPE html>\n
  <html lang="eu">\n
  <head>\n
  ... (39 more lines)

  To contain: name="bilatu"

  at tests/Feature/PartnerrakBilatuTest.php:67
     63▕         // Egin
     64▕         $erantzuna = $this->get('/partnerrak?bilatu=acme');
     65▕
     66▕         // Egiaztatu: formularioa orrian, eta inputean "acme" (false: HTMLa ihes egin gabe bilatu)
  ➜  67▕         $erantzuna->assertSee('name="bilatu"', false);
     68▕         $erantzuna->assertSee('value="acme"', false);
     69▕     }
     70▕ }
     71▕


  Tests:    1 failed, 21 passed (56 assertions)
  Duration: 0.73s
```

**Berdea.** Kontrolatzaileak `bilatu` bistara pasatzen du (bi `view()`-etan: Odoo erorita ere formularioa
agertzen da) eta bistak `GET` formularioa du. Ikus azken bertsioa behean.

```
$ docker compose exec app php artisan test
...
   PASS  Tests\Feature\PartnerrakBilatuTest
  ✓ bilatu testuarekin izenaren iragazkia bidaltzen dio odoo ri          0.02s
  ✓ bilatu gabe domeinu hutsa bidaltzen dio odoo ri                      0.01s
  ✓ bilatu hutsik domeinu hutsa bidaltzen dio odoo ri                    0.01s
  ✓ bilaketa inputak idatzitako testua mantentzen du                     0.01s
  Tests:    22 passed (57 assertions)
```

## Kodea (amaierako egoera)

### `app/Http/Controllers/OdooPartnerController.php`

```php
<?php

namespace App\Http\Controllers;

use App\Services\Odoo\OdooClient;
use App\Services\Odoo\OdooException;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OdooPartnerController extends Controller
{
    // GET /partnerrak: Odoo-ko partner-en zerrenda.
    public function index(Request $request, OdooClient $odoo): View
    {
        $bilatu = $request->query('bilatu');
        $domeinua = $this->bilaketaDomeinua($bilatu);

        try {
            $partnerrak = $odoo->searchRead('res.partner', $domeinua, ['name', 'email', 'phone']);
        } catch (OdooException $e) {
            report($e); // logean gorde, xehetasunak ikusi ahal izateko

            return view('partnerrak.index', [
                'partnerrak' => [],
                'bilatu' => $bilatu,
                'errorea' => 'Ezin izan dira partner-ak Odoo-tik kargatu. Saiatu berriro geroago.',
            ]);
        }

        return view('partnerrak.index', [
            'partnerrak' => $partnerrak,
            'bilatu' => $bilatu,
        ]);
    }

    // Bilaketa-testutik Odoo-ren domeinua eraiki.
    // 'ilike': izenean testua duten partner-ak, maiuskulak/minuskulak berdin. Testurik ez → partner guztiak.
    private function bilaketaDomeinua(?string $bilatu): array
    {
        if (filled($bilatu)) {
            return [['name', 'ilike', $bilatu]];
        }

        return [];
    }
}
```

### `resources/views/partnerrak/index.blade.php`

```blade
@extends('layouts.app')

@section('izenburua', 'Odoo-ko partner-ak')

@section('edukia')
    {{-- GET formularioa: bilaketa URLan geratzen da (/partnerrak?bilatu=acme) --}}
    <form method="GET" action="{{ route('partnerrak.index') }}">
        <label for="bilatu">Bilatu izenez</label>
        <input type="search" id="bilatu" name="bilatu" value="{{ $bilatu }}">
        <button type="submit">Bilatu</button>
    </form>

    @isset($errorea)
        <p class="errorea">{{ $errorea }}</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>Izena</th>
                    <th>Emaila</th>
                    <th>Telefonoa</th>
                </tr>
            </thead>
            <tbody>
                {{-- Odoo-n eremu hutsak "false" dira, ez "null" --}}
                @forelse ($partnerrak as $partnerra)
                    <tr>
                        <td>{{ $partnerra['name'] }}</td>
                        <td>{{ $partnerra['email'] ?: '—' }}</td>
                        <td>{{ $partnerra['phone'] ?: '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3">Ez dago partner-ik.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endisset
@endsection
```

### `tests/Feature/PartnerrakBilatuTest.php`

```php
<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// TDD: /partnerrak?bilatu=acme → Odoo-ri [['name', 'ilike', 'acme']] domeinua.
class PartnerrakBilatuTest extends TestCase
{
    public function test_bilatu_testuarekin_izenaren_iragazkia_bidaltzen_dio_odoo_ri(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        $this->get('/partnerrak?bilatu=acme');

        // Egiaztatu: Odoo-ri bidalitako domeinua
        [$eskaera] = Http::recorded()->first();
        $this->assertSame([['name', 'ilike', 'acme']], $eskaera['domain']);
    }

    public function test_bilatu_gabe_domeinu_hutsa_bidaltzen_dio_odoo_ri(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        $this->get('/partnerrak');

        // Egiaztatu: iragazkirik gabe, orain arte bezala
        [$eskaera] = Http::recorded()->first();
        $this->assertSame([], $eskaera['domain']);
    }

    public function test_bilatu_hutsik_domeinu_hutsa_bidaltzen_dio_odoo_ri(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin: formularioa ezer idatzi gabe bidalita
        $this->get('/partnerrak?bilatu=');

        // Egiaztatu: bilatu gabe bezala
        [$eskaera] = Http::recorded()->first();
        $this->assertSame([], $eskaera['domain']);
    }

    public function test_bilaketa_inputak_idatzitako_testua_mantentzen_du(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        $erantzuna = $this->get('/partnerrak?bilatu=acme');

        // Egiaztatu: formularioa orrian, eta inputean "acme" (false: HTMLa ihes egin gabe bilatu)
        $erantzuna->assertSee('name="bilatu"', false);
        $erantzuna->assertSee('value="acme"', false);
    }
}
```

## Testak: bakoitzak zer frogatzen duen

| Testa | Zer frogatzen du |
|---|---|
| `PartnerrakBilatuTest::test_bilatu_testuarekin_izenaren_iragazkia_bidaltzen_dio_odoo_ri` | `?bilatu=acme` → Odoo-ri `[['name', 'ilike', 'acme']]` domeinua. |
| `PartnerrakBilatuTest::test_bilatu_gabe_domeinu_hutsa_bidaltzen_dio_odoo_ri` | Parametrorik gabe → domeinu hutsa (partner guztiak, lehen bezala). |
| `PartnerrakBilatuTest::test_bilatu_hutsik_domeinu_hutsa_bidaltzen_dio_odoo_ri` | `?bilatu=` hutsik → domeinu hutsa (ez `['name', 'ilike', null]`). |
| `PartnerrakBilatuTest::test_bilaketa_inputak_idatzitako_testua_mantentzen_du` | Orrian `bilatu` inputa dago eta `value="acme"` du. |

Gainera, S04–S05eko 18 testak berde (guztira 22).

## Egiaztapena

```
$ docker compose exec app php artisan test

   PASS  Tests\Unit\OdooExceptionTest
  ✓ mezua eta egoera gordetzen ditu
  ✓ egoera lehenetsia 0 da

   PASS  Tests\Feature\BezeroaFactoryTest
  ✓ factoryak bezeroak sortzen ditu testen datu basean                   0.23s

   PASS  Tests\Feature\BezeroaSortuTest
  ✓ datu onekin bezeroa odoo n eta lokalean sortzen da                   0.11s
  ✓ telefonorik gabe odoo ri false bidaltzen zaio eta lokalean null      0.01s
  ✓ izenik gabe balidazio errorea eta odoo ri ez zaio deitzen            0.02s
  ✓ email okerrarekin balidazio errorea eta odoo ri ez zaio deitzen      0.02s
  ✓ email bikoiztuarekin balidazio errorea eta odoo ri ez zaio deitzen   0.02s
  ✓ odoo erorita badago ez da bezerorik gordetzen                        0.03s

   PASS  Tests\Feature\OdooClientTest
  ✓ search read ek odoo k itzultzen dituen partnerrak itzultzen ditu     0.01s
  ✓ search read ek helbide goiburu eta gorputz zuzenak bidaltzen ditu
  ✓ 401 erantzunak odoo exception jaurtitzen du egoera eta mezuarekin    0.01s
  ✓ konexio erroreak odoo exception jaurtitzen du 0 egoerarekin
  ✓ create ek vals list bidaltzen du eta lehen id a itzultzen du         0.01s

   PASS  Tests\Feature\PartnerrakBilatuTest
  ✓ bilatu testuarekin izenaren iragazkia bidaltzen dio odoo ri          0.02s
  ✓ bilatu gabe domeinu hutsa bidaltzen dio odoo ri                      0.01s
  ✓ bilatu hutsik domeinu hutsa bidaltzen dio odoo ri                    0.01s
  ✓ bilaketa inputak idatzitako testua mantentzen du                     0.01s

   PASS  Tests\Feature\PartnerrakOrriaTest
  ✓ partnerrak orriak odoo ko partnerren izenak erakusten ditu           0.01s
  ✓ odoo erorita badago orriak mezu atsegina erakusten du                0.01s
  ✓ gaki okerra bada orriak mezu atsegina erakusten du                   0.01s
  ✓ odoo k partnerrik ez badu ez dago partner ik erakusten du            0.01s

  Tests:    22 passed (57 assertions)
  Duration: 0.79s


$ docker compose stop odoo && docker compose exec app php artisan test
  Tests:    22 passed (57 assertions)
$ docker compose start odoo

# Nabigatzailean / curl, benetako Odoo-rekin
$ curl 'localhost:8000/partnerrak?bilatu=acme'
  <input type="search" id="bilatu" name="bilatu" value="acme">
  <td>Acme Corporation</td> <td>acme_corp@yourcompany.example.com</td> ...   (partner bakarra)
$ curl 'localhost:8000/partnerrak'                    → 45 <tr> (goiburua + 44 partner)
$ curl 'localhost:8000/partnerrak?bilatu=%22%3E%3Cb%3E'
  value="&quot;&gt;&lt;b&gt;"                          ← Blade-k {{ }} ihes egiten du (XSS ez)
```

MySQL-eko `bezeroak` taula: aurretik eta ondoren berdin (testek SQLite erabiltzen dute).

## Arazoak eta ikasleen akats posibleak

- **Kodea testa baino lehen idaztea**: orduan ez dugu gorria ikusten eta ez dakigu testak benetan
  zerbait probatzen duen. Test berria lehen aldian berde bada (2. testa), apurtu kodea nahita.
- **Gehiegi idaztea berdean**: 1. zikloan `filled()` zuzenean idazteak 3. testa "berde jada" utziko
  luke. Ez da larria, baina TDD-n kode minimoa idazten da eta hurrengo testak gidatzen du hurrengo urratsa.
- **`has()` vs `filled()`**: `?bilatu=` → `has()` egia, balioa `null`. Odoo-ri `['name','ilike',null]`
  bidaltzen zaio. Benetako Odoo 19-k (probatuta) 44 partner-ak itzultzen ditu kasu horretan, baina
  hori Odoo-ren barne-portaera da, ez gure kontratua: testak argi esaten du domeinua hutsik joan behar dela.
- **`assertSee('value="acme"')` `false` gabe**: lehenetsiz `assertSee`-k testua ihes egiten du
  (`value=&quot;acme&quot;`) eta ez du aurkitzen. HTML zatiak bilatzeko: `assertSee(..., false)`.
- **`{!! $bilatu !!}`** erabiltzea → XSS. Beti `{{ }}`.
- **Formularioa `POST`-ekin**: bilaketa bat `GET` da (URLan geratzen da, partekatu eta freskatu daiteke,
  eta ez du `@csrf` behar).
- **`bilatu` bistara pasatzea ahaztea errore-adarrean** → Odoo erorita dagoenean "Undefined variable
  $bilatu" (500). S05eko "Odoo erorita" eta "gaki okerra" testek harrapatzen dute (probatuta: 2 gorri).
- **Txukuntzean funtzionalitatea gehitzea**: txukuntzean testek berde jarraitu behar dute eta ez da
  test berririk behar; zerbait berria → hurrengo zikloa.
- Muga ezaguna: `?bilatu[]=x` (array bat) → `bilaketaDomeinua(?string)`-ek TypeError → 500. Ez dago
  eskakizunean; zuk zeuk ariketan (`gehienez`) balidazioa FormRequest batekin egiten da.
