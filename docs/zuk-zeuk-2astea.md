# Zuk zeuk: 2. asteko soluzioak (`product.product`)

Adarra: `irakaslea/zuk-zeuk` (ez `main`). Tag-ik ez. Adar honek S1–S3ko soluzioak zituen (`dadb417`);
`s06-amaiera` batu da (`dd0bc31`) 2. asteko test-azpiegitura (TestCase-ko `preventStrayRequests()`,
`phpunit.xml`-ko Odoo faltsua, `BezeroaFactory`, partner-en testak) hemen ere izateko.

Testak exekutatzeko (adar honetan, edukiontzi barruan):

```bash
docker compose exec app php artisan test
```

Azken emaitza: **44 test berde** (main-eko 22 + zuk zeuk-eko 22), 122 asserzio. Testek ez dute inoiz
benetako Odoo-rik deitzen (`Http::fake` + `preventStrayRequests()`), beraz Odoo gelditu arren berde daude.

| Commit | Saioa / urratsa |
|---|---|
| `dd0bc31` | s06-amaiera batu |
| `eb302d3` | S4: OdooClient-en testak product.product-ekin eta ProduktuaFactory |
| `6e4d84b` | S5: /produktuak orriaren eta produktuak sortzearen Feature testak |
| `b870ad6` … `b3ad09a` | S6: TDD, 7 ziklo + txukundu (14 commit, ikus behean) |

---

## S4: OdooClient-en testak `product.product`-ekin

Patroia `tests/Feature/OdooClientTest.php`-ren berdina, modeloa eta eremuak aldatuta. Gainera
`ProduktuaFactory` (S5ean erreferentzia bikoiztuaren testerako behar da), main-eko `BezeroaFactory`-ren
antzera.

| Fitxategia | Egoera |
|---|---|
| `tests/Feature/ProduktuaOdooClientTest.php` | berria, 4 test |
| `database/factories/ProduktuaFactory.php` | berria |
| `app/Models/Produktua.php` | aldatua (`HasFactory`) |
| `tests/Feature/ProduktuaFactoryTest.php` | berria, 1 test |

```bash
docker compose exec app php artisan make:test ProduktuaOdooClientTest
docker compose exec app php artisan make:factory ProduktuaFactory
docker compose exec app php artisan make:test ProduktuaFactoryTest
```

`tests/Feature/ProduktuaOdooClientTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Services\Odoo\OdooClient;
use App\Services\Odoo\OdooException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// Zuk zeuk S4: OdooClient-en testak, oraingoan product.product-ekin.
// Odoo-ren balio faltsuak phpunit.xml-n: url http://odoo.test, db proba, gakoa gako-faltsua.
class ProduktuaOdooClientTest extends TestCase
{
    public function test_search_read_ek_odoo_k_itzultzen_dituen_produktuak_itzultzen_ditu(): void
    {
        // Prestatu: Odoo faltsuak bi produktu itzuliko ditu
        Http::fake([
            'odoo.test/*' => Http::response([
                ['id' => 1, 'name' => 'Sarrera orokorra', 'default_code' => 'SAR-01', 'list_price' => 12.5],
                ['id' => 2, 'name' => 'Abonua', 'default_code' => false, 'list_price' => 80.5],
            ]),
        ]);

        // Egin
        $produktuak = app(OdooClient::class)->searchRead('product.product', [], ['name', 'default_code', 'list_price']);

        // Egiaztatu
        $this->assertCount(2, $produktuak);
        $this->assertSame('Sarrera orokorra', $produktuak[0]['name']);
        $this->assertSame(80.5, $produktuak[1]['list_price']);
    }

    public function test_search_read_ek_helbide_goiburu_eta_gorputz_zuzenak_bidaltzen_ditu(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        app(OdooClient::class)->searchRead('product.product', [['sale_ok', '=', true]], ['name', 'list_price']);

        // Egiaztatu: zer bidali dio gure kodeak Odoo faltsuari?
        Http::assertSent(function (Request $request) {
            return $request->url() === 'http://odoo.test/json/2/product.product/search_read'
                && $request->hasHeader('Authorization', 'Bearer gako-faltsua')
                && $request->hasHeader('X-Odoo-Database', 'proba')
                && $request['domain'] === [['sale_ok', '=', true]]
                && $request['fields'] === ['name', 'list_price'];
        });
    }

    public function test_create_ek_produktuaren_vals_list_bidaltzen_du_eta_lehen_id_a_itzultzen_du(): void
    {
        // Prestatu: Odoo-ren create-ek id-en zerrenda itzultzen du
        Http::fake([
            'odoo.test/*' => Http::response([7]),
        ]);

        // Egin
        $id = app(OdooClient::class)->create('product.product', [
            'name' => 'Sarrera orokorra',
            'default_code' => 'SAR-01',
            'list_price' => 12.5,
        ]);

        // Egiaztatu
        $this->assertSame(7, $id);
        Http::assertSent(function (Request $request) {
            return $request->url() === 'http://odoo.test/json/2/product.product/create'
                && $request['vals_list'] === [[
                    'name' => 'Sarrera orokorra',
                    'default_code' => 'SAR-01',
                    'list_price' => 12.5,
                ]];
        });
    }

    public function test_401_erantzunak_odoo_exception_jaurtitzen_du_egoera_eta_mezuarekin(): void
    {
        // Prestatu: Odoo faltsuak gaki okerra dela erantzungo du
        Http::fake([
            'odoo.test/*' => Http::response([
                'name' => 'werkzeug.exceptions.Unauthorized',
                'message' => 'Invalid apikey',
            ], 401),
        ]);

        // Egin
        try {
            app(OdooClient::class)->searchRead('product.product', [], ['name']);
            $this->fail('OdooException bat espero zen.');
        } catch (OdooException $e) {
            $salbuespena = $e;
        }

        // Egiaztatu
        $this->assertSame(401, $salbuespena->egoera);
        $this->assertSame('Invalid apikey', $salbuespena->getMessage());
    }
}
```

`database/factories/ProduktuaFactory.php`:

```php
<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

// Produktu faltsuen fabrika, testetarako: Produktua::factory()->create().
class ProduktuaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'izena' => fake()->words(2, true),
            'erreferentzia' => fake()->unique()->bothify('PRD-####'),
            'prezioa' => fake()->randomFloat(2, 1, 100),
            'odoo_id' => fake()->unique()->numberBetween(1, 100000),
        ];
    }
}
```

`app/Models/Produktua.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Produktua extends Model
{
    // Produktua::factory() erabili ahal izateko (ProduktuaFactory).
    use HasFactory;

    protected $table = 'produktuak';

    protected $fillable = ['izena', 'erreferentzia', 'prezioa', 'odoo_id'];
}
```

`tests/Feature/ProduktuaFactoryTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Models\Produktua;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// RefreshDatabase: test bakoitzaren aurretik datu-basea hutsik eta migrazioak eginda (SQLite memorian).
class ProduktuaFactoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_factoryak_produktuak_sortzen_ditu_testen_datu_basean(): void
    {
        // Prestatu: datu-basea hutsik dago (RefreshDatabase)
        $this->assertDatabaseCount('produktuak', 0);

        // Egin
        Produktua::factory()->count(3)->create();

        // Egiaztatu
        $this->assertDatabaseCount('produktuak', 3);
    }
}
```

### Testak

| Testa | Zer frogatzen du |
|---|---|
| `test_search_read_ek_odoo_k_itzultzen_dituen_produktuak_itzultzen_ditu` | `searchRead()`-ek Odoo-ren JSONa array gisa itzultzen du, produktuen eremuekin (`list_price` float) |
| `test_search_read_ek_helbide_goiburu_eta_gorputz_zuzenak_bidaltzen_ditu` | URLa `/json/2/product.product/search_read`, `Authorization` + `X-Odoo-Database` goiburuak, `domain` eta `fields` gorputzean |
| `test_create_ek_produktuaren_vals_list_bidaltzen_du_eta_lehen_id_a_itzultzen_du` | `create()`-ek `vals_list` bidaltzen du eta Odoo-ren `[7]`-tik `7` itzultzen du |
| `test_401_erantzunak_odoo_exception_jaurtitzen_du_egoera_eta_mezuarekin` | gaki okerra → `OdooException`, `egoera` 401 eta Odoo-ren mezua |
| `test_factoryak_produktuak_sortzen_ditu_testen_datu_basean` | `Produktua::factory()` badabil eta SQLite memoriako datu-basean idazten du |

### Ikasleen akats posibleak
- `80.0` prezioa itzultzen duen faltsua eta `assertSame(80.0, ...)`: **gorri**. JSON-ek `80.0` → `80` gisa
  kodetzen du eta PHP-k `int` gisa deskodetzen. Erabili hamartarrak dituen prezio bat (`80.5`) edo `assertEquals`.
- `HasFactory` ahaztea modeloan: `Call to undefined method App\Models\Produktua::factory()`.

```
$ php artisan test
  Tests:    27 passed (67 assertions)
```

---

## S5: `/produktuak` eta produktuak sortzearen Feature testak

Patroia `PartnerrakOrriaTest` eta `BezeroaSortuTest`-ena. **Ez da produkzio-koderik aldatu**: S3ko
`GordeProduktuaRequest`-ek jada zuen `'prezioa' => ['required', 'numeric', 'min:0']` eta mezu propioak.
Testek hori **babesten** dute.

| Fitxategia | Egoera |
|---|---|
| `tests/Feature/ProduktuakOrriaTest.php` | berria, 4 test |
| `tests/Feature/ProduktuaSortuTest.php` | berria, 6 test |

`tests/Feature/ProduktuakOrriaTest.php`:

```php
<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// Zuk zeuk S5: GET /produktuak orriaren testak, Odoo-k erantzun duenean eta huts egin duenean.
class ProduktuakOrriaTest extends TestCase
{
    public function test_produktuak_orriak_odoo_ko_produktuak_erakusten_ditu(): void
    {
        // Prestatu: Odoo faltsuak bi produktu itzuliko ditu
        Http::fake([
            'odoo.test/*' => Http::response([
                ['id' => 1, 'name' => 'Sarrera orokorra', 'default_code' => 'SAR-01', 'list_price' => 12.5],
                ['id' => 2, 'name' => 'Abonua', 'default_code' => false, 'list_price' => 80.0],
            ]),
        ]);

        // Egin
        $erantzuna = $this->get('/produktuak');

        // Egiaztatu: izenak, erreferentzia eta prezioa formatuarekin
        $erantzuna->assertStatus(200);
        $erantzuna->assertSee('Sarrera orokorra');
        $erantzuna->assertSee('SAR-01');
        $erantzuna->assertSee('12,50 €');
        $erantzuna->assertSee('Abonua');
        $erantzuna->assertDontSee('Ezin izan dira produktuak Odoo-tik kargatu');
    }

    public function test_odoo_erorita_badago_orriak_mezu_atsegina_erakusten_du(): void
    {
        // Prestatu: konexiorik ez
        Http::fake([
            'odoo.test/*' => Http::failedConnection(),
        ]);

        // Egin
        $erantzuna = $this->get('/produktuak');

        // Egiaztatu: 200 (ez 500!) eta mezu atsegina
        $erantzuna->assertStatus(200);
        $erantzuna->assertSee('Ezin izan dira produktuak Odoo-tik kargatu');
    }

    public function test_gaki_okerra_bada_orriak_mezu_atsegina_erakusten_du(): void
    {
        // Prestatu: Odoo-k 401 erantzungo du
        Http::fake([
            'odoo.test/*' => Http::response(['message' => 'Invalid apikey'], 401),
        ]);

        // Egin
        $erantzuna = $this->get('/produktuak');

        // Egiaztatu
        $erantzuna->assertStatus(200);
        $erantzuna->assertSee('Ezin izan dira produktuak Odoo-tik kargatu');
        $erantzuna->assertDontSee('Invalid apikey');
    }

    public function test_odoo_k_produkturik_ez_badu_ez_dago_produkturik_erakusten_du(): void
    {
        // Prestatu: zerrenda hutsa
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        $erantzuna = $this->get('/produktuak');

        // Egiaztatu
        $erantzuna->assertStatus(200);
        $erantzuna->assertSee('Ez dago produkturik');
    }
}
```

`tests/Feature/ProduktuaSortuTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Models\Produktua;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// Zuk zeuk S5: POST /produktuak, bide ona eta bide txarrak.
class ProduktuaSortuTest extends TestCase
{
    use RefreshDatabase;

    public function test_datu_onekin_produktua_odoo_n_eta_lokalean_sortzen_da(): void
    {
        // Prestatu: Odoo-k 7 id-a itzuliko du
        Http::fake([
            'odoo.test/*' => Http::response([7]),
        ]);

        // Egin
        $erantzuna = $this->post('/produktuak', [
            'izena' => 'Sarrera orokorra',
            'erreferentzia' => 'SAR-01',
            'prezioa' => '12.50',
        ]);

        // Egiaztatu: Odoo-ri bidali zaio? (prezioa zenbaki gisa, ez testu gisa)
        Http::assertSent(function (Request $request) {
            return $request->url() === 'http://odoo.test/json/2/product.product/create'
                && $request['vals_list'][0]['name'] === 'Sarrera orokorra'
                && $request['vals_list'][0]['default_code'] === 'SAR-01'
                && $request['vals_list'][0]['list_price'] === 12.5;
        });

        // Egiaztatu: guk gorde dugu, odoo_id-arekin?
        $this->assertDatabaseHas('produktuak', [
            'izena' => 'Sarrera orokorra',
            'erreferentzia' => 'SAR-01',
            'prezioa' => 12.5,
            'odoo_id' => 7,
        ]);

        // Egiaztatu: birbideratu, mezu berdearekin?
        $erantzuna->assertRedirect(route('produktuak.index'));
        $erantzuna->assertSessionHas('arrakasta');
    }

    public function test_izenik_gabe_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen(): void
    {
        // Prestatu
        Http::fake();

        // Egin
        $erantzuna = $this->post('/produktuak', [
            'izena' => '',
            'erreferentzia' => 'SAR-01',
            'prezioa' => '12.50',
        ]);

        // Egiaztatu
        $erantzuna->assertSessionHasErrors('izena');
        Http::assertNothingSent();
        $this->assertDatabaseCount('produktuak', 0);
    }

    public function test_prezio_negatiboarekin_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen(): void
    {
        // Prestatu
        Http::fake();

        // Egin
        $erantzuna = $this->post('/produktuak', [
            'izena' => 'Sarrera orokorra',
            'erreferentzia' => 'SAR-01',
            'prezioa' => '-5',
        ]);

        // Egiaztatu: errore-mezua gurea da (messages())
        $erantzuna->assertSessionHasErrors(['prezioa' => 'Prezioa ezin da negatiboa izan.']);
        Http::assertNothingSent();
        $this->assertDatabaseCount('produktuak', 0);
    }

    public function test_prezio_ez_numerikoarekin_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen(): void
    {
        // Prestatu
        Http::fake();

        // Egin
        $erantzuna = $this->post('/produktuak', [
            'izena' => 'Sarrera orokorra',
            'erreferentzia' => 'SAR-01',
            'prezioa' => 'doan',
        ]);

        // Egiaztatu
        $erantzuna->assertSessionHasErrors('prezioa');
        Http::assertNothingSent();
        $this->assertDatabaseCount('produktuak', 0);
    }

    public function test_erreferentzia_bikoiztuarekin_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen(): void
    {
        // Prestatu: erreferentzia hori duen produktu bat badago jada
        Http::fake();
        Produktua::factory()->create(['erreferentzia' => 'SAR-01']);

        // Egin
        $erantzuna = $this->post('/produktuak', [
            'izena' => 'Sarrera bikoiztua',
            'erreferentzia' => 'SAR-01',
            'prezioa' => '10',
        ]);

        // Egiaztatu: errorea, Odoo-ri ez zaio deitu eta produktu bakarra dago oraindik
        $erantzuna->assertSessionHasErrors('erreferentzia');
        Http::assertNothingSent();
        $this->assertDatabaseCount('produktuak', 1);
    }

    public function test_odoo_erorita_badago_ez_da_produkturik_gordetzen(): void
    {
        // Prestatu: konexiorik ez
        Http::fake([
            'odoo.test/*' => Http::failedConnection(),
        ]);

        // Egin: formularioaren orritik bidali (back()-ek hara itzultzen du)
        $erantzuna = $this->from(route('produktuak.create'))->post('/produktuak', [
            'izena' => 'Sarrera orokorra',
            'erreferentzia' => 'SAR-01',
            'prezioa' => '12.50',
        ]);

        // Egiaztatu: ezer ez da gorde, mezu gorria eta datuak mantenduta
        $this->assertDatabaseCount('produktuak', 0);
        $erantzuna->assertRedirect(route('produktuak.create'));
        $erantzuna->assertSessionHas('errorea');
        $erantzuna->assertSessionHasInput('izena', 'Sarrera orokorra');
        $erantzuna->assertSessionHasInput('prezioa', '12.50');
    }
}
```

### Testak

| Testa | Zer frogatzen du |
|---|---|
| `test_produktuak_orriak_odoo_ko_produktuak_erakusten_ditu` | orriak izena, erreferentzia eta prezioa (`12,50 €` formatuan) erakusten ditu |
| `test_odoo_erorita_badago_orriak_mezu_atsegina_erakusten_du` | konexio-errorea → 200 eta mezu atsegina, ez 500 |
| `test_gaki_okerra_bada_orriak_mezu_atsegina_erakusten_du` | 401 → mezu atsegina, eta Odoo-ren mezu teknikoa (`Invalid apikey`) ez da erakusten |
| `test_odoo_k_produkturik_ez_badu_ez_dago_produkturik_erakusten_du` | zerrenda hutsa → "Ez dago produkturik" |
| `test_datu_onekin_produktua_odoo_n_eta_lokalean_sortzen_da` | Odoo-ri `product.product/create` bidaltzen zaio (`list_price` **zenbaki gisa**, `12.5`), lokalean `odoo_id`-arekin gordetzen da, birbideraketa + `arrakasta` |
| `test_izenik_gabe_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen` | izena derrigorrezkoa; `assertNothingSent` |
| `test_prezio_negatiboarekin_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen` | `-5` → `prezioa` errorea, gure mezuarekin; `assertNothingSent`; ezer ez gordeta |
| `test_prezio_ez_numerikoarekin_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen` | `doan` → `prezioa` errorea; `assertNothingSent` |
| `test_erreferentzia_bikoiztuarekin_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen` | `unique:produktuak,erreferentzia` (factory-ekin aurretik bat sortuta); produktu bakarra jarraitzen du |
| `test_odoo_erorita_badago_ez_da_produkturik_gordetzen` | konexio-errorea → ezer ez gordeta, formulariora itzuli `errorea`-rekin eta datuak mantenduta |

Prezio negatiboaren testak benetan zerbait babesten duela egiaztatzeko, `min:0` kendu genuen
(commit-ean sartu gabe):

```
  ⨯ prezio negatiboarekin balidazio errorea eta odoo ri ez zaio deitzen
  Session is missing expected key [errors].
  Tests:    1 failed (1 assertions)
```

```
$ php artisan test
  Tests:    37 passed (107 assertions)
```

### Ikasleen akats posibleak
- `$request['vals_list'][0]['list_price'] === '12.50'`: kontrolatzaileak `(float)` egiten du, beraz Odoo-ri
  `12.5` zenbakia iristen zaio. `===`-k mota ere konparatzen du.
- `assertSessionHasErrors(['prezioa' => '...'])`-n mezua hitzez hitz idatzi behar da (`messages()`-ekoa).
- Odoo eroritaren testean `from(...)` ahaztea: `back()`-ek `/`-ra birbideratzen du eta `assertRedirect` gorri.

---

## S6: TDD, produktuak prezioz (eta izenez) iragazi

Eskakizuna: `/produktuak?gehienez=50` → Odoo-ri `[['list_price', '<=', 50]]`. Balio ez-numerikoa edo
negatiboa → balidazio-errorea (eta Odoo-ri deirik ez). `bilatu` eta `gehienez` batera → bi baldintzak.

`list_price` benetako Odoo-n egiaztatuta (irakurtzeko dei bat, `search_read`, `limit` 5):
`[["list_price","<=",50]]` → `Local Delivery 10.0`, `Storage Box 15.8`, `Pedal Bin 47.0`...;
`[["name","ilike","a"],["list_price","<=",50]]` ere ondo (Odoo-k AND gisa elkartzen ditu).

| Fitxategia | Egoera |
|---|---|
| `tests/Feature/ProduktuakIragaziTest.php` | berria, 7 test, banan-banan |
| `app/Http/Requests/BilatuProduktuakRequest.php` | berria (3. zikloan) |
| `app/Http/Controllers/OdooProduktuaController.php` | aldatua |
| `resources/views/produktuak/index.blade.php` | aldatua (iragazki-formularioa) |

| Commit | Urratsa |
|---|---|
| `b870ad6` | (1. gorria): ?gehienez=50 → prezioaren iragazkia Odoo-ri (testa) |
| `ec918aa` | (1. berdea): gehienez parametroa → list_price <= domeinua (float gisa) |
| `56086f7` | (2. berdea jada): gehienez gabe → domeinu hutsa (testa) |
| `802625a` | (3. gorria): ?gehienez=merkea → balidazio-errorea, Odoo-ri deirik ez (testa) |
| `7269ae2` | (3. berdea): BilatuProduktuakRequest, gehienez numeric |
| `fde0fda` | (4. gorria): ?gehienez=-5 → balidazio-errorea, Odoo-ri deirik ez (testa) |
| `31dca55` | (4. berdea): gehienez min:0 |
| `e3c1034` | (5. gorria): bilatu + gehienez batera → bi iragazkiak Odoo-ri (testa) |
| `326a77b` | (5. berdea): bilatu → name ilike, gehienez-ekin batera |
| `867756c` | (txukundu): domeinua eraikitzea iragazkiDomeinua() metodo pribatura |
| `022b6c5` | (6. gorria): iragazki-inputek idatzitako balioak mantentzen dituzte (testa) |
| `0a5930b` | (6. berdea): iragazki-formularioa (GET) produktuen orrian, balioak mantenduta |
| `c2dab7a` | (7. gorria): gehienez okerraren errore-mezua orrian (testa) |
| `b3ad09a` | (7. berdea): @error('gehienez') iragazki-formularioan |

### 1. zikloa: `?gehienez=50` → `list_price <= 50.0`

**Gorria.** Testak `50.0` (float) espero du: Odoo-ri zenbaki bat bidali nahi diogu, ez `'50'` testua.

```
$ php artisan test
...
   FAILED  Tests\Feature\ProduktuakIragaziTest > gehienez prezioarekin prezi…
  Failed asserting that two arrays are identical.
  -Array &0 [
  -    0 => Array &1 [
  -        0 => 'list_price',
  -        1 => '<=',
  -        2 => 50.0,
  -    ],
  -]
  +Array &0 []

  at tests/Feature/ProduktuakIragaziTest.php:23
     19▕         $this->get('/produktuak?gehienez=50');
     20▕
     21▕         // Egiaztatu: prezioa zenbaki gisa (50.0), ez testu gisa ('50')
     22▕         [$eskaera] = Http::recorded()->first();
  ➜  23▕         $this->assertSame([['list_price', '<=', 50.0]], $eskaera['domain']);
     24▕     }
     25▕ }
     26▕

  Tests:    1 failed, 37 passed (108 assertions)
```

**Berdea.** `index()`-en hasieran (`Illuminate\Http\Request` injektatuta):

```php
        $domeinua = [];
        if ($request->filled('gehienez')) {
            $domeinua = [['list_price', '<=', (float) $request->query('gehienez')]];
        }
```

Akats tipikoa: `(float)` gabe idaztea. Irteera (commit-ean sartu gabe):

```
  Failed asserting that two arrays are identical.
       0 => Array &1 [
           0 => 'list_price',
           1 => '<=',
  -        2 => 50.0,
  +        2 => '50',
       ],
   ]
```

Query string-eko balio guztiak **testuak** dira.

### 2. testa: `gehienez` gabe → domeinu hutsa (berde jada)

1. zikloko `if`-ak kasu hau estaltzen du. Testa portaera babesteko da. Nahita apurtuta (`if (true)`),
commit-ean sartu gabe:

```
  Failed asserting that two arrays are identical.
  -Array &0 []
  +Array &0 [
  +    0 => Array &1 [
  +        0 => 'list_price',
  +        1 => '<=',
  +        2 => 0.0,
  +    ],
  +]
```

### 3. zikloa: `?gehienez=merkea` → balidazio-errorea

**Gorria.** `Http::fake()` hutsik eta `assertNothingSent()`. Gorria interesgarria da: `(float) 'merkea'`
→ `0.0`, beraz gure kodeak Odoo-ri deitu dio (`list_price <= 0`), eta `Http::fake()`-k gorputz hutsa
itzultzen duenez, `OdooClient::call()`-ek `TypeError` jaurti du. Stack trace-a laburtuta:

```
$ php artisan test
...
   FAILED  Tests\Feature\ProduktuakIragaziTest > gehienez ez numerikoarekin…
  Session is missing expected key [errors].
Failed asserting that false is true.

The following exception occurred during the last request:

TypeError: App\Services\Odoo\OdooClient::call(): Return value must be of type array, null returned in /var/www/html/app/Services/Odoo/OdooClient.php:25
Stack trace:

----------------------------------------------------------------------------------

App\Services\Odoo\OdooClient::call(): Return value must be of type array, null returned

  at tests/Feature/ProduktuakIragaziTest.php:50
     46▕         // Egin
     47▕         $erantzuna = $this->get('/produktuak?gehienez=merkea');
     48▕
     49▕         // Egiaztatu: balidazio-errorea, eta Odoo-ri ez zaio ezer bidali
  ➜  50▕         $erantzuna->assertSessionHasErrors('gehienez');
     51▕         Http::assertNothingSent();
     52▕     }
     53▕ }
     54▕

  Tests:    1 failed, 39 passed (110 assertions)
```

**Berdea.** `BilatuProduktuakRequest` FormRequest-a (MVC zorrotza: balidazioa ez kontrolatzailean),
**soilik** `numeric` (minimoa; `min:0` hurrengo zikloan). Kontrolatzaileak `Request`-en ordez hura jasotzen du.
GET eskaera batean balidazioak huts egiten badu, Laravel-ek aurreko orrira birbideratzen du `errors`-ekin.

### 4. zikloa: `?gehienez=-5` → balidazio-errorea

**Gorria.** `-5` zenbakia da, `numeric`-ek onartzen du:

```
$ php artisan test
...
   FAILED  Tests\Feature\ProduktuakIragaziTest > gehienez negatiboarekin bal…
  Session is missing expected key [errors].
Failed asserting that false is true.

The following exception occurred during the last request:

TypeError: App\Services\Odoo\OdooClient::call(): Return value must be of type array, null returned in /var/www/html/app/Services/Odoo/OdooClient.php:25
Stack trace:

----------------------------------------------------------------------------------

App\Services\Odoo\OdooClient::call(): Return value must be of type array, null returned

  at tests/Feature/ProduktuakIragaziTest.php:63
     59▕         // Egin
     60▕         $erantzuna = $this->get('/produktuak?gehienez=-5');
     61▕
     62▕         // Egiaztatu: -5 zenbakia da, baina prezio negatiborik ez dago
  ➜  63▕         $erantzuna->assertSessionHasErrors('gehienez');
     64▕         Http::assertNothingSent();
     65▕     }
     66▕ }
     67▕

  Tests:    1 failed, 40 passed (113 assertions)
```

**Berdea.** `'min:0'` + `gehienez.min` mezua.

### 5. zikloa: `bilatu` + `gehienez` batera

**Gorria.**

```
$ php artisan test
...
   FAILED  Tests\Feature\ProduktuakIragaziTest > bilatu eta gehienez batera…
  Failed asserting that two arrays are identical.
   Array &0 [
       0 => Array &1 [
  -        0 => 'name',
  -        1 => 'ilike',
  -        2 => 'sarrera',
  -    ],
  -    1 => Array &2 [
           0 => 'list_price',
           1 => '<=',
           2 => 50.0,
       ],
   ]

  at tests/Feature/ProduktuakIragaziTest.php:79
     75▕         $this->get('/produktuak?bilatu=sarrera&gehienez=50');
     76▕
     77▕         // Egiaztatu: bi baldintzak (Odoo-k AND gisa elkartzen ditu)
     78▕         [$eskaera] = Http::recorded()->first();
  ➜  79▕         $this->assertSame([
     80▕             ['name', 'ilike', 'sarrera'],
     81▕             ['list_price', '<=', 50.0],
     82▕         ], $eskaera['domain']);
     83▕     }

  Tests:    1 failed, 41 passed (116 assertions)
```

Irakurketa: `list_price` baldintza bakarrik bidali da; `name ilike` falta da (`-` lerroak).

**Berdea.** `$domeinua = [...]` esleitu beharrean, `$domeinua[] = ...` gehitu (bestela bigarrenak lehena
zapalduko luke), eta `bilatu` arau bat FormRequest-ean.

### Txukundu: `iragazkiDomeinua()`

main-eko `bilaketaDomeinua()`-ren patroi bera. Testak berde jarraitzen dute (42).

### 6. zikloa: inputek idatzitakoa mantentzen dute

**Gorria.**

```
$ php artisan test
...
   FAILED  Tests\Feature\ProduktuakIragaziTest > iragazki inputek idatzitako…
  Expected: <!DOCTYPE html>\n
  <html lang="eu">\n
  <head>\n
  ... (40 more lines)

  To contain: name="bilatu"

  at tests/Feature/ProduktuakIragaziTest.php:96
     92▕         // Egin
     93▕         $erantzuna = $this->get('/produktuak?bilatu=sarrera&gehienez=50');
     94▕
     95▕         // Egiaztatu: formularioa orrian, eta inputetan idatzitakoa (false: HTMLa ihes egin gabe bilatu)
  ➜  96▕         $erantzuna->assertSee('name="bilatu"', false);
     97▕         $erantzuna->assertSee('value="sarrera"', false);
     98▕         $erantzuna->assertSee('name="gehienez"', false);
     99▕         $erantzuna->assertSee('value="50"', false);
    100▕     }

  Tests:    1 failed, 42 passed (117 assertions)
```

**Berdea.** GET formularioa bistan; kontrolatzaileak `bilatu` eta `gehienez` bistara pasatzen ditu
(bi `return`-etan, Odoo erorita dagoenean ere formularioa ikusten baita).

### 7. zikloa: errore-mezua orrian

**Gorria.** `from(route('produktuak.index'))->followingRedirects()`: balidazioak birbideratu ondoren,
orria marrazten da; mezua ez dago:

```
$ php artisan test
...
   FAILED  Tests\Feature\ProduktuakIragaziTest > gehienez okerraren errore m…
  Expected: <!DOCTYPE html>\n
  <html lang="eu">\n
  <head>\n
  ... (51 more lines)

  To contain: Gehienezko prezioa ezin da negatiboa izan.

  at tests/Feature/ProduktuakIragaziTest.php:116
    112▕             ->get('/produktuak?gehienez=-5');
    113▕
    114▕         // Egiaztatu: gure mezua orrian
    115▕         $erantzuna->assertStatus(200);
  ➜ 116▕         $erantzuna->assertSee('Gehienezko prezioa ezin da negatiboa izan.');
    117▕     }
    118▕ }
    119▕

  Tests:    1 failed, 43 passed (122 assertions)
```

**Berdea.** `@error('gehienez')` formularioan (S3ko formularioen estilo berean).

```
$ php artisan test
  Tests:    44 passed (122 assertions)
```

### Azken kodea

`tests/Feature/ProduktuakIragaziTest.php`:

```php
<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// Zuk zeuk S6 (TDD): /produktuak?gehienez=50 → Odoo-ri [['list_price', '<=', 50]] domeinua.
class ProduktuakIragaziTest extends TestCase
{
    public function test_gehienez_prezioarekin_prezioaren_iragazkia_bidaltzen_dio_odoo_ri(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        $this->get('/produktuak?gehienez=50');

        // Egiaztatu: prezioa zenbaki gisa (50.0), ez testu gisa ('50')
        [$eskaera] = Http::recorded()->first();
        $this->assertSame([['list_price', '<=', 50.0]], $eskaera['domain']);
    }

    public function test_gehienez_gabe_domeinu_hutsa_bidaltzen_dio_odoo_ri(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        $this->get('/produktuak');

        // Egiaztatu: iragazkirik gabe, orain arte bezala
        [$eskaera] = Http::recorded()->first();
        $this->assertSame([], $eskaera['domain']);
    }

    public function test_gehienez_ez_numerikoarekin_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen(): void
    {
        // Prestatu
        Http::fake();

        // Egin
        $erantzuna = $this->get('/produktuak?gehienez=merkea');

        // Egiaztatu: balidazio-errorea, eta Odoo-ri ez zaio ezer bidali
        $erantzuna->assertSessionHasErrors('gehienez');
        Http::assertNothingSent();
    }

    public function test_gehienez_negatiboarekin_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen(): void
    {
        // Prestatu
        Http::fake();

        // Egin
        $erantzuna = $this->get('/produktuak?gehienez=-5');

        // Egiaztatu: -5 zenbakia da, baina prezio negatiborik ez dago
        $erantzuna->assertSessionHasErrors('gehienez');
        Http::assertNothingSent();
    }

    public function test_bilatu_eta_gehienez_batera_bi_iragazkiak_bidaltzen_dizkio_odoo_ri(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        $this->get('/produktuak?bilatu=sarrera&gehienez=50');

        // Egiaztatu: bi baldintzak (Odoo-k AND gisa elkartzen ditu)
        [$eskaera] = Http::recorded()->first();
        $this->assertSame([
            ['name', 'ilike', 'sarrera'],
            ['list_price', '<=', 50.0],
        ], $eskaera['domain']);
    }

    public function test_iragazki_inputek_idatzitako_balioak_mantentzen_dituzte(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        $erantzuna = $this->get('/produktuak?bilatu=sarrera&gehienez=50');

        // Egiaztatu: formularioa orrian, eta inputetan idatzitakoa (false: HTMLa ihes egin gabe bilatu)
        $erantzuna->assertSee('name="bilatu"', false);
        $erantzuna->assertSee('value="sarrera"', false);
        $erantzuna->assertSee('name="gehienez"', false);
        $erantzuna->assertSee('value="50"', false);
    }

    public function test_gehienez_okerraren_errore_mezua_produktuen_orrian_erakusten_da(): void
    {
        // Prestatu: birbideratu ondoren orriak Odoo-ri deituko dio (iragazkirik gabe)
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin: produktuen orritik bidali, eta birbideraketari jarraitu
        $erantzuna = $this->from(route('produktuak.index'))
            ->followingRedirects()
            ->get('/produktuak?gehienez=-5');

        // Egiaztatu: gure mezua orrian
        $erantzuna->assertStatus(200);
        $erantzuna->assertSee('Gehienezko prezioa ezin da negatiboa izan.');
    }
}
```

`app/Http/Requests/BilatuProduktuakRequest.php`:

```php
<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// GET /produktuak-en iragazkiak (query string-a).
class BilatuProduktuakRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'bilatu' => ['nullable', 'string', 'max:255'],
            'gehienez' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'gehienez.numeric' => 'Gehienezko prezioak zenbaki bat izan behar du.',
            'gehienez.min' => 'Gehienezko prezioa ezin da negatiboa izan.',
        ];
    }
}
```

`app/Http/Controllers/OdooProduktuaController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Http\Requests\BilatuProduktuakRequest;
use App\Services\Odoo\OdooClient;
use App\Services\Odoo\OdooException;
use Illuminate\View\View;

class OdooProduktuaController extends Controller
{
    // GET /produktuak: Odoo-ko produktuen zerrenda.
    // BilatuProduktuakRequest-ek iragazkiak balidatzen ditu Odoo-ri deitu aurretik.
    public function index(BilatuProduktuakRequest $request, OdooClient $odoo): View
    {
        $bilatu = $request->query('bilatu');
        $gehienez = $request->query('gehienez');
        $domeinua = $this->iragazkiDomeinua($bilatu, $gehienez);

        try {
            $produktuak = $odoo->searchRead('product.product', $domeinua, ['name', 'default_code', 'list_price']);
        } catch (OdooException $e) {
            report($e);

            return view('produktuak.index', [
                'produktuak' => [],
                'bilatu' => $bilatu,
                'gehienez' => $gehienez,
                'errorea' => 'Ezin izan dira produktuak Odoo-tik kargatu. Saiatu berriro geroago.',
            ]);
        }

        return view('produktuak.index', [
            'produktuak' => $produktuak,
            'bilatu' => $bilatu,
            'gehienez' => $gehienez,
        ]);
    }

    // Iragazkietatik Odoo-ren domeinua eraiki. Baldintza bakoitza bere aldetik gehitzen da;
    // Odoo-k AND gisa elkartzen ditu. Iragazkirik ez → produktu guztiak.
    // gehienez (float): Odoo-ri zenbakia bidali behar zaio, ez '50' testua.
    private function iragazkiDomeinua(?string $bilatu, ?string $gehienez): array
    {
        $domeinua = [];

        if (filled($bilatu)) {
            $domeinua[] = ['name', 'ilike', $bilatu];
        }

        if (filled($gehienez)) {
            $domeinua[] = ['list_price', '<=', (float) $gehienez];
        }

        return $domeinua;
    }
}
```

`resources/views/produktuak/index.blade.php`:

```blade
@extends('layouts.app')

@section('izenburua', 'Odoo-ko produktuak')

@section('edukia')
    {{-- GET formularioa: iragazkiak URLan geratzen dira (/produktuak?bilatu=sarrera&gehienez=50) --}}
    <form method="GET" action="{{ route('produktuak.index') }}">
        <label for="bilatu">Bilatu izenez</label>
        <input type="search" id="bilatu" name="bilatu" value="{{ $bilatu }}">

        <label for="gehienez">Gehienezko prezioa (€)</label>
        <input type="number" step="0.01" min="0" id="gehienez" name="gehienez" value="{{ $gehienez }}">

        <button type="submit">Iragazi</button>
        @error('gehienez') <br><span class="eremu-errorea">{{ $message }}</span> @enderror
    </form>

    @isset($errorea)
        <p class="errorea">{{ $errorea }}</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>Izena</th>
                    <th>Erreferentzia</th>
                    <th>Prezioa</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($produktuak as $produktua)
                    <tr>
                        <td>{{ $produktua['name'] }}</td>
                        <td>{{ $produktua['default_code'] ?: '—' }}</td>
                        <td>{{ number_format($produktua['list_price'], 2, ',', '.') }} €</td>
                    </tr>
                @empty
                    <tr><td colspan="3">Ez dago produkturik.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endisset
@endsection
```

### Testak

| Testa | Zer frogatzen du |
|---|---|
| `test_gehienez_prezioarekin_prezioaren_iragazkia_bidaltzen_dio_odoo_ri` | `?gehienez=50` → `[['list_price', '<=', 50.0]]`, zenbaki gisa |
| `test_gehienez_gabe_domeinu_hutsa_bidaltzen_dio_odoo_ri` | iragazkirik gabe → `[]` (produktu guztiak) |
| `test_gehienez_ez_numerikoarekin_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen` | `merkea` → `gehienez` errorea, Odoo-ri deirik ez |
| `test_gehienez_negatiboarekin_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen` | `-5` → `gehienez` errorea, Odoo-ri deirik ez |
| `test_bilatu_eta_gehienez_batera_bi_iragazkiak_bidaltzen_dizkio_odoo_ri` | `[['name', 'ilike', 'sarrera'], ['list_price', '<=', 50.0]]` |
| `test_iragazki_inputek_idatzitako_balioak_mantentzen_dituzte` | formularioa orrian, `value="sarrera"` eta `value="50"` |
| `test_gehienez_okerraren_errore_mezua_produktuen_orrian_erakusten_da` | birbideratu ondoren "Gehienezko prezioa ezin da negatiboa izan." orrian |

### Ikasleen akats posibleak
- `(float)` ahaztea → `'50'` testua Odoo-ri (ikus 1. zikloa).
- `$domeinua = [...]` bi aldiz → bigarren iragazkiak lehena zapaltzen du (5. zikloa).
- Balidazioa kontrolatzailean `(float)`-en ondoren egitea: `'merkea'` → `0.0` eta Odoo-ri deitzen zaio.
  FormRequest-a kontrolatzailea exekutatu **aurretik** balidatzen da.
- 3. eta 4. gorriek `TypeError` erakusten dute (`Http::fake()` hutsak gorputz hutsa itzultzen du).
  Mezu nagusia `Session is missing expected key [errors]` da; stack trace-a ez da arazoa, sintoma baizik.
- Bistara `bilatu`/`gehienez` pasatzea ahaztea Odoo erorita dagoen `return`-ean → `Undefined variable $bilatu`
  (egiaztatuta: S5eko `odoo erorita badago...` eta `gaki okerra bada...` testak gorri jartzen dira).
