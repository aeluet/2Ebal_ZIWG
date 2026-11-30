# S05 laburpena: 1. asteko fluxuen Feature testak

Tag-a: `s05-amaiera` (2h saioa).

Helburua: 1. astean eskuz egindako probak (orria ireki, Odoo gelditu, formularioa bete, email
bikoiztua...) Feature test bihurtu. Bide ona eta, batez ere, **bide txarrak**: Odoo erorita, gaki
okerra, datu okerrak. "Ez da ezer gertatu" ere egiaztatzen da: taula hutsik, Odoo-ri ez zaio deitu.

## Sortutako / aldatutako fitxategiak

| Fitxategia | Egoera |
|---|---|
| `tests/Feature/PartnerrakOrriaTest.php` | berria (`make:test`) |
| `tests/Feature/BezeroaSortuTest.php` | berria (`make:test`) |
| `phpunit.xml` | aldatua (`LOG_CHANNEL=null`) |

1. asteko koderik **ez** da aldatu.

```bash
docker compose exec app php artisan make:test PartnerrakOrriaTest
docker compose exec app php artisan make:test BezeroaSortuTest
docker compose exec app php artisan test
```

## Kodea (live-coding ordenan)

### 1. `tests/Feature/PartnerrakOrriaTest.php`

`assertSee` / `assertDontSee`: testak erantzunaren HTMLa irakurtzen du. Lehen testean errore-mezua
**ez** dagoela ere egiaztatzen da (bestela, beti errore-mezua erakusten duen orri batek ere pasatuko luke).
Bigarren testa da garrantzitsuena: 1. asteko B plana (Odoo erorita → 200 eta mezu atsegina) benetan
dabilela frogatzen du.

```php
<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// GET /partnerrak orriaren testak: Odoo-k erantzun duenean eta Odoo-k huts egin duenean.
class PartnerrakOrriaTest extends TestCase
{
    public function test_partnerrak_orriak_odoo_ko_partnerren_izenak_erakusten_ditu(): void
    {
        // Prestatu: Odoo faltsuak bi partner itzuliko ditu
        Http::fake([
            'odoo.test/*' => Http::response([
                ['id' => 1, 'name' => 'Ane', 'email' => 'ane@antzokia.eus', 'phone' => false],
                ['id' => 2, 'name' => 'Iker', 'email' => 'iker@antzokia.eus', 'phone' => '943000111'],
            ]),
        ]);

        // Egin
        $erantzuna = $this->get('/partnerrak');

        // Egiaztatu
        $erantzuna->assertStatus(200);
        $erantzuna->assertSee('Ane');
        $erantzuna->assertSee('Iker');
        $erantzuna->assertDontSee('Ezin izan dira partner-ak Odoo-tik kargatu');
    }

    public function test_odoo_erorita_badago_orriak_mezu_atsegina_erakusten_du(): void
    {
        // Prestatu: konexiorik ez
        Http::fake([
            'odoo.test/*' => Http::failedConnection(),
        ]);

        // Egin
        $erantzuna = $this->get('/partnerrak');

        // Egiaztatu: 200 (ez 500!) eta mezu atsegina
        $erantzuna->assertStatus(200);
        $erantzuna->assertSee('Ezin izan dira partner-ak Odoo-tik kargatu');
    }

    public function test_gaki_okerra_bada_orriak_mezu_atsegina_erakusten_du(): void
    {
        // Prestatu: Odoo-k 401 erantzungo du
        Http::fake([
            'odoo.test/*' => Http::response(['message' => 'Invalid apikey'], 401),
        ]);

        // Egin
        $erantzuna = $this->get('/partnerrak');

        // Egiaztatu
        $erantzuna->assertStatus(200);
        $erantzuna->assertSee('Ezin izan dira partner-ak Odoo-tik kargatu');
        $erantzuna->assertDontSee('Invalid apikey');
    }

    public function test_odoo_k_partnerrik_ez_badu_ez_dago_partner_ik_erakusten_du(): void
    {
        // Prestatu: zerrenda hutsa
        Http::fake([
            'odoo.test/*' => Http::response([]),
        ]);

        // Egin
        $erantzuna = $this->get('/partnerrak');

        // Egiaztatu
        $erantzuna->assertStatus(200);
        $erantzuna->assertSee('Ez dago partner-ik');
    }
}
```

### 2. `tests/Feature/BezeroaSortuTest.php`

**CSRF**: formularioak `@csrf` behar du nabigatzailean (bestela 419 "Page Expired"), baina testetan
**ez** da tokenik bidali behar: Laravel-ek CSRF middleware-a (Laravel 13-n `PreventRequestForgery`)
automatikoki saltatzen du testak exekutatzean (`runningUnitTests()`). Horregatik `$this->post('/bezeroak', [...])` nahikoa da.

`RefreshDatabase`: test bakoitza taula hutsarekin hasten da. Email bikoiztuaren testean, aurretiko
bezeroa Factory-arekin sortzen da.

`$this->from(...)`: kontrolatzaileak `back()` erabiltzen du; testean "nondik nator" adierazi behar da,
bestela `/`-ra birbideratzen du.

```php
<?php

namespace Tests\Feature;

use App\Models\Bezeroa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// POST /bezeroak: bide ona eta bide txarrak.
// CSRF tokena ez da behar: Laravel-ek automatikoki desaktibatzen du testetan.
class BezeroaSortuTest extends TestCase
{
    use RefreshDatabase;

    public function test_datu_onekin_bezeroa_odoo_n_eta_lokalean_sortzen_da(): void
    {
        // Prestatu: Odoo-k 42 id-a itzuliko du
        Http::fake([
            'odoo.test/*' => Http::response([42]),
        ]);

        // Egin
        $erantzuna = $this->post('/bezeroak', [
            'izena' => 'Ane',
            'emaila' => 'ane@antzokia.eus',
            'telefonoa' => '943000111',
        ]);

        // Egiaztatu: Odoo-ri bidali zaio?
        Http::assertSent(function (Request $request) {
            return $request->url() === 'http://odoo.test/json/2/res.partner/create'
                && $request['vals_list'][0]['name'] === 'Ane'
                && $request['vals_list'][0]['email'] === 'ane@antzokia.eus';
        });

        // Egiaztatu: guk gorde dugu, odoo_id-arekin?
        $this->assertDatabaseHas('bezeroak', [
            'izena' => 'Ane',
            'emaila' => 'ane@antzokia.eus',
            'telefonoa' => '943000111',
            'odoo_id' => 42,
        ]);

        // Egiaztatu: birbideratu, mezu berdearekin?
        $erantzuna->assertRedirect(route('partnerrak.index'));
        $erantzuna->assertSessionHas('arrakasta');
    }

    public function test_telefonorik_gabe_odoo_ri_false_bidaltzen_zaio_eta_lokalean_null(): void
    {
        // Prestatu
        Http::fake([
            'odoo.test/*' => Http::response([43]),
        ]);

        // Egin
        $this->post('/bezeroak', [
            'izena' => 'Iker',
            'emaila' => 'iker@antzokia.eus',
            'telefonoa' => '',
        ]);

        // Egiaztatu: Odoo-n "hutsa" false da; lokalean null
        Http::assertSent(function (Request $request) {
            return $request['vals_list'][0]['phone'] === false;
        });
        $this->assertDatabaseHas('bezeroak', [
            'emaila' => 'iker@antzokia.eus',
            'telefonoa' => null,
            'odoo_id' => 43,
        ]);
    }

    public function test_izenik_gabe_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen(): void
    {
        // Prestatu
        Http::fake();

        // Egin
        $erantzuna = $this->post('/bezeroak', [
            'izena' => '',
            'emaila' => 'ane@antzokia.eus',
        ]);

        // Egiaztatu
        $erantzuna->assertSessionHasErrors('izena');
        Http::assertNothingSent();
        $this->assertDatabaseCount('bezeroak', 0);
    }

    public function test_email_okerrarekin_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen(): void
    {
        // Prestatu
        Http::fake();

        // Egin
        $erantzuna = $this->post('/bezeroak', [
            'izena' => 'Ane',
            'emaila' => 'ez-da-emaila',
        ]);

        // Egiaztatu
        $erantzuna->assertSessionHasErrors('emaila');
        Http::assertNothingSent();
        $this->assertDatabaseCount('bezeroak', 0);
    }

    public function test_email_bikoiztuarekin_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen(): void
    {
        // Prestatu: email hori duen bezero bat badago jada
        Http::fake();
        Bezeroa::factory()->create(['emaila' => 'ane@antzokia.eus']);

        // Egin
        $erantzuna = $this->post('/bezeroak', [
            'izena' => 'Ane Bikoiztua',
            'emaila' => 'ane@antzokia.eus',
        ]);

        // Egiaztatu: errorea, Odoo-ri ez zaio deitu eta bezero bakarra dago oraindik
        $erantzuna->assertSessionHasErrors('emaila');
        Http::assertNothingSent();
        $this->assertDatabaseCount('bezeroak', 1);
    }

    public function test_odoo_erorita_badago_ez_da_bezerorik_gordetzen(): void
    {
        // Prestatu: konexiorik ez
        Http::fake([
            'odoo.test/*' => Http::failedConnection(),
        ]);

        // Egin: formularioaren orritik bidali (back()-ek hara itzultzen du)
        $erantzuna = $this->from(route('bezeroak.create'))->post('/bezeroak', [
            'izena' => 'Ane',
            'emaila' => 'ane@antzokia.eus',
        ]);

        // Egiaztatu: ezer ez da gorde, mezu gorria eta datuak mantenduta
        $this->assertDatabaseCount('bezeroak', 0);
        $erantzuna->assertRedirect(route('bezeroak.create'));
        $erantzuna->assertSessionHas('errorea');
        $erantzuna->assertSessionHasInput('izena', 'Ane');
        $erantzuna->assertSessionHasInput('emaila', 'ane@antzokia.eus');
    }
}
```

### 3. `phpunit.xml` (lerro bat gehitu)

Kontrolatzaileek `report($e)` egiten dute; testetan Odoo-ren erroreak nahita simulatzen ditugunez,
stack trace guztiak `storage/logs/laravel.log`-en idazten ziren (garapeneko logak zikinduz).
Testetan logak ez gorde:

```xml
        <env name="LOG_CHANNEL" value="null"/>
```

## Testak: bakoitzak zer frogatzen duen

| Testa | Zer frogatzen du |
|---|---|
| `PartnerrakOrriaTest::test_partnerrak_orriak_odoo_ko_partnerren_izenak_erakusten_ditu` | Odoo-k bi partner → 200, "Ane" eta "Iker" orrian, errore-mezurik ez. |
| `PartnerrakOrriaTest::test_odoo_erorita_badago_orriak_mezu_atsegina_erakusten_du` | Konexiorik ez → 200 (ez 500) eta "Ezin izan dira partner-ak Odoo-tik kargatu". |
| `PartnerrakOrriaTest::test_gaki_okerra_bada_orriak_mezu_atsegina_erakusten_du` | 401 → mezu atsegina, eta Odoo-ren barne-mezua ("Invalid apikey") ez da erabiltzaileari erakusten. |
| `PartnerrakOrriaTest::test_odoo_k_partnerrik_ez_badu_ez_dago_partner_ik_erakusten_du` | Zerrenda hutsa → "Ez dago partner-ik". |
| `BezeroaSortuTest::test_datu_onekin_bezeroa_odoo_n_eta_lokalean_sortzen_da` | `create` deia izen eta emailarekin; lokalean `odoo_id` 42-rekin; `partnerrak.index`-era birbideratu eta `arrakasta` flash mezua. |
| `BezeroaSortuTest::test_telefonorik_gabe_odoo_ri_false_bidaltzen_zaio_eta_lokalean_null` | Telefono hutsa → Odoo-ra `phone => false`, lokalean `telefonoa` `null`. |
| `BezeroaSortuTest::test_izenik_gabe_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen` | `izena` errorea, `Http::assertNothingSent()`, taula hutsik. |
| `BezeroaSortuTest::test_email_okerrarekin_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen` | `emaila` errorea, Odoo-ri ez zaio deitu, taula hutsik. |
| `BezeroaSortuTest::test_email_bikoiztuarekin_balidazio_errorea_eta_odoo_ri_ez_zaio_deitzen` | Factory-ko bezeroaren email bera → `emaila` errorea, Odoo-ri ez zaio deitu, bezero bakarra. |
| `BezeroaSortuTest::test_odoo_erorita_badago_ez_da_bezerorik_gordetzen` | Konexiorik ez → taula hutsik, formulariora itzuli, `errorea` flash mezua eta `old()` balioak saioan (`withInput`). |

Gainera, S04ko 8 testak (guztira 18).

## Egiaztapena

```
$ docker compose exec app php artisan test

   PASS  Tests\Unit\OdooExceptionTest
  ✓ mezua eta egoera gordetzen ditu
  ✓ egoera lehenetsia 0 da

   PASS  Tests\Feature\BezeroaFactoryTest
  ✓ factoryak bezeroak sortzen ditu testen datu basean                   0.19s

   PASS  Tests\Feature\BezeroaSortuTest
  ✓ datu onekin bezeroa odoo n eta lokalean sortzen da                   0.07s
  ✓ telefonorik gabe odoo ri false bidaltzen zaio eta lokalean null      0.01s
  ✓ izenik gabe balidazio errorea eta odoo ri ez zaio deitzen            0.01s
  ✓ email okerrarekin balidazio errorea eta odoo ri ez zaio deitzen      0.01s
  ✓ email bikoiztuarekin balidazio errorea eta odoo ri ez zaio deitzen   0.01s
  ✓ odoo erorita badago ez da bezerorik gordetzen                        0.02s

   PASS  Tests\Feature\OdooClientTest
  ✓ search read ek odoo k itzultzen dituen partnerrak itzultzen ditu     0.01s
  ✓ search read ek helbide goiburu eta gorputz zuzenak bidaltzen ditu
  ✓ 401 erantzunak odoo exception jaurtitzen du egoera eta mezuarekin
  ✓ konexio erroreak odoo exception jaurtitzen du 0 egoerarekin
  ✓ create ek vals list bidaltzen du eta lehen id a itzultzen du

   PASS  Tests\Feature\PartnerrakOrriaTest
  ✓ partnerrak orriak odoo ko partnerren izenak erakusten ditu           0.01s
  ✓ odoo erorita badago orriak mezu atsegina erakusten du
  ✓ gaki okerra bada orriak mezu atsegina erakusten du
  ✓ odoo k partnerrik ez badu ez dago partner ik erakusten du

  Tests:    18 passed (52 assertions)
  Duration: 0.59s


$ docker compose stop odoo && docker compose exec app php artisan test
  Tests:    18 passed (52 assertions)
$ docker compose start odoo
MySQL-eko bezeroak: aurretik eta ondoren berdin (0 errenkada, checksum 0, create_time aldatu gabe).
```

### Nahita apurtu: test bakoitza gorri jartzen da?

Aldaketa bakoitza egin, `php artisan test` exekutatu eta berriro desegin (`git checkout`).

```
A) BezeroaController: lehenik lokala (Bezeroa::create), gero Odoo
  ⨯ odoo erorita badago ez da bezerorik gordetzen
  Failed asserting that table [bezeroak] matches expected entries count of 0. Entries found: 1.
  Tests:    1 failed, 17 passed

B) BezeroaController: 'phone' => $datuak['telefonoa'] ?? null   (false-ren ordez)
  ⨯ telefonorik gabe odoo ri false bidaltzen zaio eta lokalean null
  An expected request was not recorded.
  Tests:    1 failed, 17 passed

C) BezeroaController: ->withInput() kendu
  ⨯ odoo erorita badago ez da bezerorik gordetzen
  Failed asserting that null matches expected 'Ane'.   (assertSessionHasInput('izena', 'Ane'))
  Tests:    1 failed, 17 passed

D) OdooPartnerController: catch (OdooException ...) → catch (\RuntimeException ...)
  ⨯ odoo erorita badago orriak mezu atsegina erakusten du
  ⨯ gaki okerra bada orriak mezu atsegina erakusten du
  Expected response status code [200] but received 500.
  Tests:    2 failed, 16 passed

E) GordeBezeroaRequest: 'unique:bezeroak,emaila' kendu
  ⨯ email bikoiztuarekin balidazio errorea eta odoo ri ez zaio deitzen
  Session is missing expected key [errors].
  Tests:    1 failed, 17 passed
```

A) da 1. asteko "mina" testetan: ordena aldatzean, Odoo erorita dagoenean bezeroa lokalean
geratzen da `odoo_id`-rik gabe. Testak berehala harrapatzen du.

## Arazoak eta ikasleen akats posibleak

- **`$this->from(...)` ahaztea** Odoo erorita testean → `back()`-ek `/`-ra birbideratzen du eta
  `assertRedirect(route('bezeroak.create'))` gorri jartzen da.
- **`assertSessionHasErrors('izena')` vs `assertSessionHasErrors()`**: argumenturik gabe, edozein
  errorek pasatzen du; eremuaren izena jarri, zer egiaztatzen den argi izateko.
- **`Http::assertNothingSent()` `Http::fake()` gabe**: fake-rik gabe Laravel-ek ez ditu deiak
  grabatzen, eta `assertNothingSent()`-ek beti pasatuko luke (ezer ez frogatuz). Horregatik bide txarretako testek `Http::fake()` hutsa egiten dute "Prestatu"-n.
- **`RefreshDatabase` ahaztea** `BezeroaSortuTest`-en → "no such table: bezeroak" (SQLite memorian
  hutsik dago migraziorik gabe).
- **`assertSee('Ane')`** HTMLa ihes eginda bilatzen du (`e()`); karaktere bereziak dituzten testuekin
  (`&`, `<`), `assertSee($testua, false)` edo `assertSeeText`.
- **`assertDatabaseHas(..., ['telefonoa' => null])`** → `IS NULL` bilatzen du; `''` gordeko balitz,
  gorri.
- **Test berria lehen aldian berde**: apurtu kodea nahita (goiko A–E) eta ziurtatu gorri jartzen dela.
  Bestela, agian testak ez du ezer probatzen.
- **CSRF**: testetan ez da `_token` bidali behar. Nabigatzailean bai: `@csrf` gabe 419.
