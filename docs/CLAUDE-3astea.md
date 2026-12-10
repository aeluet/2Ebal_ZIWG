## 3. eta 4. asteko tag-ak: Queue, Scheduler eta Email (orain eraiki: s07–s10)

**Egutegi berria (irakasleak erabakia):** Gabonak aurretik bi aste geratzen dira. 3. astean queue-a (S7–S8) eta scheduler-aren muina (S9). 4. asteko lehen saioak (S10) scheduler-a osatzen du eta email-a hasten du. Horregatik, **s07–s09 tag-etan ez dago Mailable-ik**: `failed()`-ek egoera aldatu eta log-ean idazten du, ez du email-ik bidaltzen.

**Hasi aurretik:**
- Abiapuntua `s06-amaiera` da (edo `main`, s06 ondoren dokumentazioa bakarrik badu). Egiaztatu `git log s06-amaiera..main -- app tests routes database config`: kode-aldaketarik badago, gelditu eta galdetu.
- Laneko kopia garbi egon behar da. Irakaslearen karpetan jarraipenik gabeko fitxategiak egon daitezke (`Dockerfile.prod`, `.dockerignore`...): **ez ukitu, ez gehitu commit-etara**. Egoera nahasia badago, gelditu eta galdetu.
- Aurreko asteetako arauak indarrean: PHPUnit, testen izenak euskaraz, `// Prestatu` / `// Egin` / `// Egiaztatu`, benetako Odoo-rik ez testetan, Odoo itzalita ere test guztiak berde.

### Erabaki teknikoak (aste osorako)
- Queue driver-a: `database` (`.env.example`-n jada `QUEUE_CONNECTION=database`; `jobs` eta `failed_jobs` taulak Laravel-en migrazioetan daude). Ez Redis.
- Testetan `QUEUE_CONNECTION=sync` mantendu (`phpunit.xml`), eta kontrolatzailearen testetan `Queue::fake()`.
- **Saiakerak eta itxaronaldiak Job-ean definitzen dira**, ez komando-lerroan: `public $tries = 3;` eta `public $backoff = [10, 30, 60];`. `docker-compose.yml`-ko `queue` zerbitzuaren komandoa sinplifikatu: `php artisan queue:work --verbose` (aukerak bi tokitan egoteak ikasleak nahasten ditu).
- Job-ari modeloa pasatzen zaio (`SerializesModels`), ez array bat. Laburpenean azaldu: ilaran id-a bakarrik gordetzen da, eta Job-a exekutatzean modeloa datu-basetik berriro kargatzen da.
- Kodea live-coding-erako: Job bakarra, komando bakarra, abstrakzio berririk ez.

### `s07-amaiera` (3h saioa): bezeroa orain gorde, Odoo-ra gero bidali
- Migrazio berria: `bezeroak.egoera` zutabea (`string`, lehenetsia `'zain'`). Balioak: `zain`, `baieztatua`, `huts`. Ez erabili `enum` zutaberik (SQLite/MySQL desberdintasunak); string + modeloan konstanteak (`Bezeroa::ZAIN`...) nahikoa.
- `app/Jobs/SortuPartnerOdoon.php` (`ShouldQueue`):
  - `handle(OdooClient $odoo)`: `odoo_id` badu, ezer ez egin (idenpotentzia, oinarrizkoa). Bestela `create('res.partner', ...)`, `odoo_id` gorde eta `egoera = baieztatua`.
  - `OdooException`-a ez harrapatu `handle()`-n: Job-ak huts egin behar du, queue-ak berriro saia dadin.
- `BezeroaController@store` berregituratu:
  1. Balidatu.
  2. `Bezeroa::create([... 'egoera' => 'zain'])`.
  3. `SortuPartnerOdoon::dispatch($bezeroa)`.
  4. Berehala birbideratu mezu honekin: "X bezeroa gorde da. Odoo-ra bidaltzen ari gara."
  - Kontrolatzailetik `OdooClient` eta `try/catch` desagertzen dira. Laburpenean nabarmendu: kontrolatzailea meheagoa da.
- Bezeroen zerrenda lokala: `GET /bezeroak` (`BezeroaController@index`), taula izena, emaila, egoera (kolorearekin) eta `odoo_id`. Birbideraketa orri honetara, ez `/partnerrak`-era. Esteka layout-eko menuan.
- `docker compose --profile queue up -d` eta `docker compose logs -f queue` README-n eta laburpenean.
- **Testak (garrantzitsua, saioaren parte da):** `BezeroaSortuTest` apurtu egingo da, portaera aldatu delako. Hori ikasgaia da. Laburpenean, testen irteera gorria hitzez hitz aldatu aurretik. Gero:
  - Kontrolatzailearen testak `Queue::fake()`-rekin: datu onak → bezeroa `zain` egoeran DB-an, `Queue::assertPushed(SortuPartnerOdoon::class)`, `Http::assertNothingSent()`.
  - `test_odoo_erorita_badago_ez_da_bezerorik_gordetzen` → berridatzi: orain bezeroa **gordetzen da** `zain` egoeran (izena ere aldatu). Laburpenean azaldu zergatik den hori 1. asteko "mina"-ren konponbidea.
  - Balidazio-testek bere horretan jarraitu behar dute (`Queue::assertNothingPushed()` gehitu).

**Egiaztapena:**
- `docker compose stop odoo` → formularioak berehala erantzuten du, bezeroa `zain` agertzen da zerrendan.
- `docker compose start odoo` → saiakeraren batean Job-ak arrakasta du eta bezeroa `baieztatua` egoerara pasatzen da, `odoo_id`-arekin (Odoo-ren UI-an ikusi).
- `queue` edukiontzia itzalita → bezeroak `zain` geratzen dira, `jobs` taulan ilaran. Piztean, prozesatzen dira.
- `php artisan test` berde.

### `s08-amaiera` (2h saioa): huts egiten duenean
- Job-ean `$tries = 3`, `$backoff = [10, 30, 60]` eta `failed(Throwable $e)`: `egoera = huts` eta `Log::error(...)` bezeroaren id-arekin.
- **Idenpotentzia benetakoa:** Odoo-k partner-a sortu badu baina erantzuna galdu bada (timeout), hurrengo saiakerak bikoiztu egingo luke. `create` aurretik, `searchRead('res.partner', [['email', '=', $emaila]], ['id'], 1)`: aurkitzen badu, id hori erabili. Laburpenean adibide konkretu batekin azaldu.
- Admin-entzako berriz saiatzeko aukera: `POST /bezeroak/{bezeroa}/berriz-saiatu` → `huts` egoeran badago, `zain` jarri eta dispatch berriro. Botoia zerrendan, `huts` egoerakoetan bakarrik. (Autentifikaziorik ez oraindik; laburpenean aipatu ekoizpenean admin-entzat babestu behar dela.)
- Komandoak dokumentatu laburpenean eta README-n: `queue:failed`, `queue:retry all`, `queue:flush`, `queue:restart`. Eta **kodea aldatu ondoren worker-a berrabiarazi beharra** (benetako adibidearekin: aldaketa bat egin, ez da ikusten, `queue:restart`, orain bai).
- Testak (`tests/Feature/SortuPartnerOdoonTest.php`), Job-a zuzenean exekutatuz (`(new SortuPartnerOdoon($bezeroa))->handle(app(OdooClient::class))` edo `dispatchSync`):
  - Odoo-k id bat → `odoo_id` eta `baieztatua`.
  - Odoo-n email hori duen partner-a badago → ez da `create`-rik bidaltzen, id hori gordetzen da.
  - `odoo_id` badu jada → Odoo-ri ez zaio deitzen.
  - Odoo erorita → salbuespena jaurtitzen da (ez da isilik harrapatzen).
  - `failed()` → `huts`.
  - Berriz saiatzeko ibilbidea: `huts` → `zain` + `Queue::assertPushed`; `baieztatua` egoeran → ez da ezer bidaltzen.

**Egiaztapena:**
- Gaki okerra `.env`-n + `queue:restart` → 3 saiakera log-ean, ~100 s-ko tartean, eta bezeroa `huts`. `queue:failed`-ek Job-a erakusten du.
- Gakoa zuzendu + `queue:restart` + "Berriz saiatu" botoia → `baieztatua`.
- `php artisan test` berde.

### `s09-amaiera` (2h saioa): Scheduler-aren muina
Saio laburra da: komandoa, programazioa eta edukiontzia bakarrik. Testak eta gatazken azalpena `s10`-era doaz.
- `app/Console/Commands/SinkronizatuPartnerrak.php`, `odoo:sinkronizatu-partnerrak`:
  - Odoo-tik emaila duten partner-ak irakurri (`[['email', '!=', false]]`, `['name', 'email', 'phone']`, muga 200).
  - `Bezeroa::updateOrCreate(['odoo_id' => $id], [...izena, emaila, telefonoa..., 'egoera' => 'baieztatua'])`. **Odoo da nagusia.**
  - Email-gatazkaren babesa (lokalean email hori beste `odoo_id` batekin): saltatu eta `$this->warn()`. 3-4 lerro, klasean azalpen laburrarekin; sakonago `s10`-en. Hau gabe, komandoa erori egin daiteke klasean.
  - Amaieran: "X sortuta, Y eguneratuta, Z saltatuta". `OdooException` → errore-mezua eta `Command::FAILURE`.
  - Sinkronizazio osoa, ez inkrementala.
- `routes/console.php`: `Schedule::command('odoo:sinkronizatu-partnerrak')->everyFiveMinutes()->withoutOverlapping();` (klasean `everyMinute()` emaitza azkar ikusteko; laburpenean aipatu).
- `scheduler` edukiontzia: `docker compose --profile scheduler up -d`, `docker compose logs -f scheduler`.
- Laburpenean eta README-n: `schedule:list`, `schedule:test`, eta zergatik `schedule:work` edukiontzian eta ez cron (ekoizpenean cron + `schedule:run`: lerro bat, ez inplementatu).
- Testik ez tag honetan (`s10`-en). Aurreko testek berde jarraitu behar dute.

**Egiaztapena:**
- Odoo-ren UI-an partner berri bat emailarekin → minutu batera (`everyMinute`) `/bezeroak`-en.
- Odoo-n partner baten izena aldatu → lokalean aldatuta.
- `scheduler` itzalita → ez da ezer sinkronizatzen; eskuz `php artisan odoo:sinkronizatu-partnerrak` → bai.
- `php artisan test` berde.

### `s10-amaiera` (3h saioa, 4. astea): Scheduler-a osatu (≈1h) + Email-aren hasiera (≈2h)
**1. zatia: scheduler-a osatu**
- Testak (`tests/Feature/SinkronizatuPartnerrakTest.php`, `$this->artisan(...)`): partner berria → bezero berria; izena aldatuta → eguneratuta; email-gatazka → saltatu, beste bezeroa ukitu gabe, arrakasta; Odoo erorita → `assertFailed()`, DB-a ukitu gabe.
- Ilara eta scheduler-a elkarrekin: `bezeroak:berriz-saiatu` komandoa. `huts` egoeran ordubete baino gehiago daramaten bezeroak → `zain` + dispatch. Programatuta orduro. Testa: `Queue::fake` + `assertPushed` (huts zaharra bai, huts berria ez, baieztatua ez).

**2. zatia: email-a**
- `app/Mail/OngietorriMezua.php` Mailable, Markdown txantiloiarekin (euskaraz), `ShouldQueue`.
- `SortuPartnerOdoon` Job-ak arrakasta duenean, ongietorri-emaila bezeroari (`Mail::to($bezeroa->emaila)->send(...)`; ilaran, `ShouldQueue`-ri esker).
- `.env.example`: `MAIL_MAILER=smtp`, `MAIL_HOST=mailpit`, `MAIL_PORT=1025`. Mailpit-en ikusi (`localhost:8025`).
- Testak: `Mail::fake()`, `Mail::assertQueued(OngietorriMezua::class, fn ...)`; Job-ak huts egiten badu, email-ik ez.

**Egiaztapena:** test guztiak berde · bezero bat sortu → Mailpit-en ongietorri-emaila Odoo-k baietz esan ondoren · Odoo erorita → email-ik ez · `huts` bezeroak orduro berriz saiatzen dira (`schedule:test`-ekin probatu).

### "Zuk zeuk" soluzioak (`irakaslea/zuk-zeuk` adarra)
Produktuak lokalean gordetzen dira jada (S3ko Bonus, 2. asteko soluzioetan). Hor oinarrituta:
- S7: `SortuProduktuaOdoon` Job-a; produktuen formularioak `zain` egoeran gorde eta dispatch. Testak `Queue::fake`-rekin.
- S8: `failed()` → `huts`, idenpotentzia `default_code`-arekin (barne-erreferentzia) bilatuz; Job-aren testak.
- S9: `odoo:sinkronizatu-produktuak` komandoa (izena eta prezioa Odoo-tik), 10 minuturo. Bonus: inkrementala, `write_date`-rekin eta azken sinkronizazioaren data `Cache`-n gordeta.
- S10: komandoaren testak; `produktuak:berriz-saiatu`; produktu berria sortzean admin-ari email bat ilaratik.
- Produktuen soluzioak 2. astean lokalean gordetzen ez badira, gelditu eta galdetu.

### Laburpenak
`docs/laburpena-s07.md`, `-s08.md`, `-s09.md`, aurreko formatuan, eta:
- s07: testen irteera gorria berregituratu ondoren, eta nola konpondu den.
- s08: gaki okerrarekin hiru saiakeren log-a (denborekin).
- s09: `schedule:list`-en irteera eta sinkronizazio baten irteera.
- s10: Mailpit-eko emailaren deskribapena eta `schedule:test`-en irteera.

### 4. asteko gainerakoa (orain EZ eraiki)
| Tag | Saioa | Edukia |
|---|---|---|
| s11 | 4. ast. 2h | Email-a osatu: `failed()` → admin-ari email-a; integrazio osoaren errepasoa (fluxu guztia, logak, `queue:restart`); ekoizpenerako desberdintasunak (cron, Supervisor/systemd) |
| s12 | 4. ast. 2h | Banakako egiaztapen-ariketa (live-coding-ik gabe) |

**Ez egin push-ik.** Irakasleak igoko ditu tag-ak saioz saio.
