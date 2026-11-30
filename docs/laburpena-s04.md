# S04 laburpena: testen oinarriak eta Odoo faltsua

Tag-a: `s04-amaiera` (3h saioa).

Helburua: PHPUnit-ekin lehen testak idatzi (Unit eta Feature), testen datu-basea MySQL-etik
bereizi (SQLite memorian), Factory-ak eta `RefreshDatabase` ezagutu, eta Odoo **faltsu** bat
prestatu `Http::fake()`-rekin. `Http::preventStrayRequests()`-ek bermatzen du testek ez dutela
inoiz benetako Odoo-rik deitzen.

## Sortutako / aldatutako fitxategiak

| Fitxategia | Egoera |
|---|---|
| `phpunit.xml` | aldatua (Odoo-ren balio faltsuak) |
| `tests/Unit/ExampleTest.php`, `tests/Feature/ExampleTest.php` | ezabatuak |
| `tests/TestCase.php` | aldatua (`Http::preventStrayRequests()`) |
| `tests/Unit/OdooExceptionTest.php` | berria (`make:test --unit`) |
| `database/factories/BezeroaFactory.php` | berria (`make:factory`) |
| `app/Models/Bezeroa.php` | aldatua (`HasFactory`) |
| `tests/Feature/BezeroaFactoryTest.php` | berria (`make:test`) |
| `tests/Feature/OdooClientTest.php` | berria (`make:test`) |

```bash
docker compose exec app rm tests/Unit/ExampleTest.php tests/Feature/ExampleTest.php
docker compose exec app php artisan make:test OdooExceptionTest --unit
docker compose exec app php artisan make:factory BezeroaFactory --model=Bezeroa
docker compose exec app php artisan make:test BezeroaFactoryTest
docker compose exec app php artisan make:test OdooClientTest
docker compose exec app php artisan test
```

## Kodea (live-coding ordenan)

### 1. `phpunit.xml` (`<php>` atala)

Laravel 13-k `DB_CONNECTION=sqlite` eta `DB_DATABASE=:memory:` **aktibatuta** dakartza jada
(lehengo bertsioetan iruzkinduta zeuden). Saioan erakutsi eta azaldu: lerro hauek gabe, testek
`.env`-ko MySQL-a erabiliko lukete, eta `RefreshDatabase`-k garapeneko taulak ezabatuko lituzke.
Gehitu dugun bakarra: Odoo-ren balio faltsuak, benetako URL eta gakoa testetan ez erabiltzeko.

```xml
    <php>
        <env name="APP_ENV" value="testing"/>
        <env name="APP_MAINTENANCE_DRIVER" value="file"/>
        <env name="BCRYPT_ROUNDS" value="4"/>
        <env name="BROADCAST_CONNECTION" value="null"/>
        <env name="CACHE_STORE" value="array"/>
        <env name="DB_CONNECTION" value="sqlite"/>
        <env name="DB_DATABASE" value=":memory:"/>
        <env name="DB_URL" value=""/>
        <env name="MAIL_MAILER" value="array"/>
        <env name="QUEUE_CONNECTION" value="sync"/>
        <env name="SESSION_DRIVER" value="array"/>
        <env name="PULSE_ENABLED" value="false"/>
        <env name="TELESCOPE_ENABLED" value="false"/>
        <env name="NIGHTWATCH_ENABLED" value="false"/>
        <!-- Odoo faltsua: testetan ez da inoiz benetako Odoo-rik ez benetako gakorik erabiltzen -->
        <env name="ODOO_URL" value="http://odoo.test"/>
        <env name="ODOO_DB" value="proba"/>
        <env name="ODOO_API_KEY" value="gako-faltsua"/>
    </php>
```

### 2. `tests/TestCase.php`

```php
<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Segurtasun-sarea: Http::fake()-k prestatu ez duen HTTP dei orok testa geldituko du.
        // Testetan ez da inoiz benetako Odoo-rik deitzen.
        Http::preventStrayRequests();
    }
}
```

### 3. `tests/Unit/OdooExceptionTest.php`

Unit testa: `PHPUnit\Framework\TestCase`-tik heredatzen du (ez Laravel-enetik). Azkarra, ez du
aplikazioa abiarazten.

```php
<?php

namespace Tests\Unit;

use App\Services\Odoo\OdooException;
use PHPUnit\Framework\TestCase;

// Unit testa: klase bakar bat, isolatuta. Ez du Laravel behar.
class OdooExceptionTest extends TestCase
{
    public function test_mezua_eta_egoera_gordetzen_ditu(): void
    {
        // Prestatu + Egin
        $salbuespena = new OdooException('Invalid apikey', 401);

        // Egiaztatu
        $this->assertSame('Invalid apikey', $salbuespena->getMessage());
        $this->assertSame(401, $salbuespena->egoera);
    }

    public function test_egoera_lehenetsia_0_da(): void
    {
        // Prestatu + Egin: egoerarik gabe (konexio-errorea)
        $salbuespena = new OdooException('Ezin da Odoo-rekin konektatu');

        // Egiaztatu
        $this->assertSame(0, $salbuespena->egoera);
    }
}
```

### 4. `database/factories/BezeroaFactory.php`

```php
<?php

namespace Database\Factories;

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
        ];
    }
}
```

### 5. `app/Models/Bezeroa.php` (osorik)

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Bezeroa extends Model
{
    // Bezeroa::factory() erabili ahal izateko (BezeroaFactory).
    use HasFactory;

    // Laravel-ek "bezeroas" asmatuko luke; taularen izena guk esaten diogu.
    protected $table = 'bezeroak';

    protected $fillable = ['izena', 'emaila', 'telefonoa', 'odoo_id'];
}
```

### 6. `tests/Feature/BezeroaFactoryTest.php`

`RefreshDatabase` eta Factory-ak ikusteko test txikia. Gainera, `config('database.default')`
`sqlite` dela egiaztatzen du: testek ez dute MySQL-a ukitzen.

```php
<?php

namespace Tests\Feature;

use App\Models\Bezeroa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// RefreshDatabase: test bakoitzaren aurretik datu-basea hutsik eta migrazioak eginda (SQLite memorian).
class BezeroaFactoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_factoryak_bezeroak_sortzen_ditu_testen_datu_basean(): void
    {
        // Prestatu: datu-basea hutsik dago (RefreshDatabase)
        $this->assertDatabaseCount('bezeroak', 0);

        // Egin
        Bezeroa::factory()->count(3)->create();

        // Egiaztatu
        $this->assertDatabaseCount('bezeroak', 3);
        $this->assertSame('sqlite', config('database.default'));
    }
}
```

### 7. `tests/Feature/OdooClientTest.php`

Feature-n dago Laravel-en edukiontzia behar duelako (`config()`, `Http` fasadea, `app()`).
Konexio-errorea simulatzeko `Http::failedConnection()` erabiltzen da: Laravel 13-n badago
(`vendor/laravel/framework/src/Illuminate/Http/Client/Factory.php`), eta Guzzle-ren
`ConnectException` bat sortzen du, Odoo itzalita dagoenean bezala ("Could not resolve host").

```php
<?php

namespace Tests\Feature;

use App\Services\Odoo\OdooClient;
use App\Services\Odoo\OdooException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// Feature-n dago, Laravel-en edukiontzia (config, Http fasadea...) behar duelako.
// Odoo-ren balio faltsuak phpunit.xml-n: url http://odoo.test, db proba, gakoa gako-faltsua.
class OdooClientTest extends TestCase
{
    public function test_search_read_ek_odoo_k_itzultzen_dituen_partnerrak_itzultzen_ditu(): void
    {
        // Prestatu: Odoo faltsuak bi partner itzuliko ditu
        Http::fake([
            'odoo.test/*' => Http::response([
                ['id' => 1, 'name' => 'Ane', 'email' => 'ane@antzokia.eus', 'phone' => false],
                ['id' => 2, 'name' => 'Iker', 'email' => 'iker@antzokia.eus', 'phone' => '943000111'],
            ]),
        ]);

        // Egin
        $partnerrak = app(OdooClient::class)->searchRead('res.partner', [], ['name', 'email', 'phone']);

        // Egiaztatu
        $this->assertCount(2, $partnerrak);
        $this->assertSame('Ane', $partnerrak[0]['name']);
        $this->assertSame('Iker', $partnerrak[1]['name']);
    }

    public function test_search_read_ek_helbide_goiburu_eta_gorputz_zuzenak_bidaltzen_ditu(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        app(OdooClient::class)->searchRead('res.partner', [['is_company', '=', true]], ['name', 'email']);

        // Egiaztatu: zer bidali dio gure kodeak Odoo faltsuari?
        Http::assertSent(function (Request $request) {
            return $request->url() === 'http://odoo.test/json/2/res.partner/search_read'
                && $request->hasHeader('Authorization', 'Bearer gako-faltsua')
                && $request->hasHeader('X-Odoo-Database', 'proba')
                && $request['domain'] === [['is_company', '=', true]]
                && $request['fields'] === ['name', 'email'];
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
            app(OdooClient::class)->searchRead('res.partner', [], ['name']);
            $this->fail('OdooException bat espero zen.');
        } catch (OdooException $e) {
            $salbuespena = $e;
        }

        // Egiaztatu
        $this->assertSame(401, $salbuespena->egoera);
        $this->assertSame('Invalid apikey', $salbuespena->getMessage());
    }

    public function test_konexio_erroreak_odoo_exception_jaurtitzen_du_0_egoerarekin(): void
    {
        // Prestatu: Odoo ez dago (konexiorik ez)
        Http::fake([
            'odoo.test/*' => Http::failedConnection(),
        ]);

        // Egin
        try {
            app(OdooClient::class)->searchRead('res.partner', [], ['name']);
            $this->fail('OdooException bat espero zen.');
        } catch (OdooException $e) {
            $salbuespena = $e;
        }

        // Egiaztatu
        $this->assertSame(0, $salbuespena->egoera);
        $this->assertStringContainsString('Ezin da Odoo-rekin konektatu', $salbuespena->getMessage());
    }

    public function test_create_ek_vals_list_bidaltzen_du_eta_lehen_id_a_itzultzen_du(): void
    {
        // Prestatu: Odoo-ren create-ek id-en zerrenda itzultzen du
        Http::fake([
            'odoo.test/*' => Http::response([42]),
        ]);

        // Egin
        $id = app(OdooClient::class)->create('res.partner', ['name' => 'Ane', 'email' => 'ane@antzokia.eus']);

        // Egiaztatu
        $this->assertSame(42, $id);
        Http::assertSent(function (Request $request) {
            return $request->url() === 'http://odoo.test/json/2/res.partner/create'
                && $request['vals_list'] === [['name' => 'Ane', 'email' => 'ane@antzokia.eus']];
        });
    }
}
```

## Testak: bakoitzak zer frogatzen duen

| Testa | Zer frogatzen du |
|---|---|
| `OdooExceptionTest::test_mezua_eta_egoera_gordetzen_ditu` | `OdooException`-ek mezua (`getMessage()`) eta HTTP egoera (`egoera`) gordetzen ditu. |
| `OdooExceptionTest::test_egoera_lehenetsia_0_da` | Egoerarik ematen ez bada, `egoera` 0 da (konexio-errorea). |
| `BezeroaFactoryTest::test_factoryak_bezeroak_sortzen_ditu_testen_datu_basean` | `RefreshDatabase`-k taula hutsik uzten du, `Bezeroa::factory()` dabil eta testen DB-a SQLite da. |
| `OdooClientTest::test_search_read_ek_odoo_k_itzultzen_dituen_partnerrak_itzultzen_ditu` | `searchRead()`-ek Odoo-ren erantzuna (bi partner) array gisa itzultzen du. |
| `OdooClientTest::test_search_read_ek_helbide_goiburu_eta_gorputz_zuzenak_bidaltzen_ditu` | URLa `/json/2/res.partner/search_read`, `Authorization: Bearer ...`, `X-Odoo-Database` eta gorputzeko `domain`/`fields` zuzenak dira. |
| `OdooClientTest::test_401_erantzunak_odoo_exception_jaurtitzen_du_egoera_eta_mezuarekin` | 401 erantzuna → `OdooException`, `egoera` 401 eta Odoo-ren `message`-a ("Invalid apikey"). |
| `OdooClientTest::test_konexio_erroreak_odoo_exception_jaurtitzen_du_0_egoerarekin` | Konexiorik ez → `OdooException`, `egoera` 0 eta "Ezin da Odoo-rekin konektatu" mezua. |
| `OdooClientTest::test_create_ek_vals_list_bidaltzen_du_eta_lehen_id_a_itzultzen_du` | `create()`-k `vals_list` zerrenda bidaltzen du `/create`-ra eta lehen id-a (42) itzultzen du. |

## Egiaztapena

```
$ docker compose exec app php artisan test

   PASS  Tests\Unit\OdooExceptionTest
  ✓ mezua eta egoera gordetzen ditu
  ✓ egoera lehenetsia 0 da

   PASS  Tests\Feature\BezeroaFactoryTest
  ✓ factoryak bezeroak sortzen ditu testen datu basean                   0.18s

   PASS  Tests\Feature\OdooClientTest
  ✓ search read ek odoo k itzultzen dituen partnerrak itzultzen ditu     0.03s
  ✓ search read ek helbide goiburu eta gorputz zuzenak bidaltzen ditu
  ✓ 401 erantzunak odoo exception jaurtitzen du egoera eta mezuarekin    0.01s
  ✓ konexio erroreak odoo exception jaurtitzen du 0 egoerarekin          0.01s
  ✓ create ek vals list bidaltzen du eta lehen id a itzultzen du

  Tests:    8 passed (16 assertions)
  Duration: 0.54s


# Odoo itzalita
$ docker compose stop odoo
$ docker compose exec app php artisan test
  Tests:    8 passed (16 assertions)
$ docker compose start odoo

# Fake bat ahaztuta (lehen testeko Http::fake() kenduta), sarea piztuta:
  FAILED  Tests\Feature\OdooClientTest > search read…  StrayRequestException
  Attempted request to [http://odoo.test/json/2/res.partner/search_read] without a matching fake.
  Tests:    1 failed (0 assertions)

# Fake bat ahaztuta ETA Http::preventStrayRequests() iruzkinduta: benetako deia saiatzen da
  FAILED  Tests\Feature\OdooClientTest > search read ek odoo…  OdooException
  Ezin da Odoo-rekin konektatu: cURL error 7: Failed to connect to odoo.test port 80 after 36 ms:
  Could not connect to server (...) for http://odoo.test/json/2/res.partner/search_read
  Tests:    1 failed (0 assertions)
(biak berriro jarrita → 8 passed)

# Garapeneko MySQL-a ez da ukitu (testen aurretik eta ondoren berdin)
$ docker compose exec mysql mysql -uantzokia -p antzokia -e "SELECT COUNT(*) FROM bezeroak; CHECKSUM TABLE bezeroak;
    SELECT table_name, create_time FROM information_schema.tables WHERE table_schema='antzokia'
    AND table_name IN ('bezeroak','migrations');"
  aurretik:  0 | antzokia.bezeroak 0 | bezeroak 2026-11-30 13:39:41 | migrations 2026-11-30 11:22:37
  ondoren:   0 | antzokia.bezeroak 0 | bezeroak 2026-11-30 13:39:41 | migrations 2026-11-30 11:22:37
  (testek MySQL erabiliko balute, RefreshDatabase-k taulak berriro sortuko lituzke → create_time aldatuko litzateke)
```

Oharra: "sarerik gabe" kasuan ere testa gorri dago, baina **ausaz** dago gorri: `odoo.test` ez delako
existitzen. `phpunit.xml`-ko `ODOO_URL` gabe, testak benetako Odoo-ri (eta benetako gakoarekin!)
deituko lioke, eta agian berde jarriko litzateke. Horregatik behar dira biak: balio faltsuak eta sarea.

## Arazoak eta ikasleen akats posibleak

- **`parent::setUp()` ahaztea** `TestCase::setUp()`-en → Laravel ez da abiarazten: "A facade root has
  not been set" edo antzeko errore arraroak.
- **Unit testa Laravel-en `Tests\TestCase`-tik heredatuz** dabil, baina motelagoa da. Eta alderantziz:
  `config()`, `Http::` edo `app()` erabiltzen dituen testa `PHPUnit\Framework\TestCase`-tik heredatuz
  → "A facade root has not been set". Horregatik dago `OdooClientTest` Feature-n.
- **Metodoaren izena `test_`-ekin ez hastea** → PHPUnit-ek ez du exekutatzen (ez da gorri ez berde,
  besterik gabe ez da agertzen). Konpondu `test_` aurrizkiarekin edo `#[Test]` atributuarekin.
- **`php artisan config:cache` egin bada** garapenean, testek cache-ko konfigurazioa (MySQL!) erabil
  dezakete. Konponbidea: `php artisan config:clear` testak exekutatu aurretik.
- **`Http::fake()` URL-eredu okerrarekin** (adib. `'odoo/*'` `'odoo.test/*'`-ren ordez) → fake-a ez
  dator bat eta `StrayRequestException` jasotzen da. Mezuak esaten du zein URLtara saiatu den.
- **`hasHeader('Authorization', 'gako-faltsua')`** → huts egiten du: `withToken()`-ek `Bearer ` aurrizkia
  gehitzen du.
- **`$request['domain']` vs `$request->data()`**: biak dabiltza JSON gorputzarekin; `===` erabiltzean
  ordena eta motak berdinak izan behar dira.
- **`try/catch`-en `$this->fail()` ahaztea** → salbuespenik jaurtitzen ez bada, `$salbuespena`
  definitu gabe dago eta errore nahasgarria ematen du. `fail()`-ek mezu argia ematen du.
- **Factory-an `unique()` ahaztea** emailarentzat → noizbehinka "UNIQUE constraint failed" (ausazko
  testak: batzuetan bai, besteetan ez).
- `Http::failedConnection()` ez badago (Laravel bertsio zaharra), konexio-errorea callback batekin simula daiteke:
  `Http::fake(fn () => throw new ConnectionException('...'))`.
