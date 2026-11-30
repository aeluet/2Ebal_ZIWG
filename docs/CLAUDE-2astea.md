## 2. asteko tag-ak: PHPUnit (orain eraiki behar direnak)

**Hasi aurretik:** egiaztatu `main`-en egoera `s03-amaiera`-rekiko (`git log s03-amaiera..main`). s03 ondoren commit-ik badago, gelditu eta galdetu irakasleari: s04 `s03-amaiera`-tik abiatu behar da.

Arau orokorrak aste honetarako:
- PHPUnit bakarrik (Laravel-ek dakarrena). **Ez Pest.**
- Testak edukiontzian: `docker compose exec app php artisan test`.
- Testen izenak euskaraz eta deskribatzaileak, `test_` aurrizkiarekin: `test_odoo_erorita_badago_ez_da_bezerorik_gordetzen()`.
- Test bakoitzean hiru bloke, iruzkin batekin: `// Prestatu`, `// Egin`, `// Egiaztatu`.
- **Testetan ez da inoiz benetako Odoo-rik deitzen.** Odoo itzalita dagoela ere, test guztiak berde egon behar dute (egiaztatu `docker compose stop odoo` eginda).
- Ez aldatu 1. asteko kodea testak pasatzeko, salbu eta akats erreal bat aurkitzen bada. Kasu horretan, gelditu eta galdetu.

### `s04-amaiera` (3h saioa): oinarriak eta Odoo faltsua
- `phpunit.xml`: `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:` (Laravel-en fitxategian iruzkinduta daudenak aktibatu). Egiaztatu testek ez dutela garapeneko MySQL-a ukitzen.
- `tests/TestCase.php`: `setUp()`-en `Http::preventStrayRequests();` (test guztietarako segurtasun-sarea).
- Ezabatu Laravel-en `ExampleTest` biak.
- `database/factories/BezeroaFactory.php` eta `Bezeroa` modeloan `HasFactory`.
- `tests/Unit/OdooExceptionTest.php`: mezua eta egoera gordetzen ditu; egoera lehenetsia 0.
- `tests/Feature/OdooClientTest.php` (Laravel-en edukiontzia behar duelako, Feature-n):
  - `searchRead()`: `Http::fake()` bi partner-ekin → bi itzultzen ditu.
  - `Http::assertSent()`: URLa (`/json/2/res.partner/search_read`), `Authorization` goiburua, `X-Odoo-Database` goiburua eta gorputzeko `domain`/`fields`.
  - 401 erantzuna → `OdooException`, egoera 401 eta Odoo-ren `message`-a.
  - Konexio-errorea → `OdooException`, egoera 0. Erabili Laravel bertsio honek konexio-errorea simulatzeko eskaintzen duena (adib. `Http::failedConnection()`); **egiaztatu** existitzen dela, bestela `ConnectionException` jaurti fake-aren callback batean.
  - `create()`: `vals_list` bidaltzen du eta lehen id-a itzultzen du.
- Konfigurazio-balio faltsuak testetan (`config(['services.odoo.url' => 'http://odoo.test', ...])` edo `phpunit.xml`-n), benetako gakoa ez erabiltzeko.

**Egiaztapena:** `php artisan test` berde · Odoo itzalita ere berde · `preventStrayRequests` kenduta eta fake bat ahaztuta, testak huts egiten du (egiaztatu behin eta berriro jarri) · MySQL-eko `bezeroak` taula ez da aldatu testak exekutatu ondoren.

### `s05-amaiera` (2h saioa): 1. asteko fluxuen Feature testak
- `tests/Feature/PartnerrakOrriaTest.php`:
  - Odoo-k bi partner → 200, bi izenak orrian (`assertSee`), errore-mezua ez (`assertDontSee`).
  - Konexiorik ez → 200 (ez 500), errore-mezu atsegina orrian.
  - Gaki okerra (401) → mezu atsegina.
  - Zerrenda hutsa → "Ez dago partner-ik".
- `tests/Feature/BezeroaSortuTest.php`:
  - Datu onak → `Http::assertSent` (`create`, `vals_list`-en izena eta emaila), `assertDatabaseHas('bezeroak', [..., 'odoo_id' => 42])`, birbideraketa eta `arrakasta` flash mezua.
  - Telefonorik gabe → Odoo-ri `phone => false` bidaltzen zaio; lokalean `null`.
  - Izenik gabe / email okerra / email bikoiztua (Factory-arekin) → `assertSessionHasErrors`, `Http::assertNothingSent()`, `assertDatabaseCount('bezeroak', ...)` aldatu gabe.
  - Odoo erorita → `assertDatabaseCount('bezeroak', 0)`, `errorea` flash mezua, `withInput` (old balioak saioan).
- CSRF: testetan Laravel-ek automatikoki desaktibatzen du; laburpenean aipatu.

**Egiaztapena:** test guztiak berde · bakoitza nahita apurtuz gero gorri jartzen da (adib. kontrolatzailean ordena aldatu: lehenik lokala, gero Odoo → "Odoo erorita" testak gorri).

### `s06-amaiera` (2h saioa): TDD, partner-ak izenez bilatu
Eskakizuna: `/partnerrak?bilatu=acme` → Odoo-ri `[['name', 'ilike', 'acme']]` domeinua. Bilatu gabe edo hutsik → domeinu hutsa. Bistan bilaketa-formulario bat (`GET`), idatzitako testua mantenduta.

**TDD prozesua commit-etan islatu behar da**, irakasleak gidan gorri/berde urratsak erakutsi ahal izateko. Eskakizun bakoitzeko:
1. Commit bat test berriarekin (gorria). Laburpenean, `php artisan test`-en irteera gorria hitzez hitz.
2. Commit bat kode minimoarekin (berdea).
3. Txukuntzeko zerbait badago, commit bat (berdea jarraituz).

Testen ordena: (1) `?bilatu=acme` → domeinua; (2) bilatu gabe → domeinu hutsa (seguruenik berde jada: laburpenean azaldu zergatik); (3) `?bilatu=` hutsik → domeinu hutsa; (4) inputak `value`-n testua mantentzen du.
- Bilaketaren logika ez kontrolatzailean pilatu: domeinua eraikitzea leku argi batean (kontrolatzaileko metodo pribatu txiki bat nahikoa da; ez sortu klase berririk).

**Egiaztapena:** S4–S5eko test guztiak berde jarraitzen dute · laburpenean gorri/berde ziklo bakoitzaren irteera.

### "Zuk zeuk" soluzioak (`irakaslea/zuk-zeuk` adarra, ez `main`)
- S4: `OdooClient`-en testak `product.product`-ekin (irakurri, sortu, 401).
- S5: `/produktuak` orriaren eta produktuak sortzearen Feature testak; prezio negatiboa → balidazio-errorea eta `assertNothingSent`.
- S6 (TDD): `/produktuak?gehienez=50` → `[['list_price', '<=', 50]]`; balio ez-numerikoa edo negatiboa → balidazio-errorea; `bilatu` + `gehienez` batera.

### Laburpenak
`docs/laburpena-s04.md`, `-s05.md`, `-s06.md`, aurreko formatuan. Gainera, test bakoitzeko lerro bat: izena + zer frogatzen duen. s06-n, gorri/berde irteerak.

**Ez egin push-ik.** Irakasleak igoko ditu tag-ak saioz saio.
