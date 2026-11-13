# "Zuk zeuk" soluzioak: S1–S3 `product.product`-ekin

Adarra: `irakaslea/zuk-zeuk` (`s03-amaiera`-tik abiatuta). **Ez nahastu `main`-eko tag-ekin.**

Ikasleek live-coding-eko patroi bera errepikatzen dute, `res.partner`-en ordez `product.product` erabiliz.
`OdooClient`, `OdooException` eta layout-a ez dira aldatzen: berrerabili egiten dira.

| `res.partner` (klasean) | `product.product` (zuk zeuk) |
|---|---|
| `name` / `email` / `phone` | `name` / `default_code` / `list_price` |
| `bezeroak` taula, `emaila` bakarra | `produktuak` taula, `erreferentzia` bakarra |
| `/partnerrak` | `/produktuak` |
| `/bezeroak/sortu` | `/produktuak/sortu` |

```bash
docker compose exec app php artisan make:controller OdooProduktuaController
docker compose exec app php artisan make:migration create_produktuak_table
docker compose exec app php artisan make:model Produktua
docker compose exec app php artisan make:request GordeProduktuaRequest
docker compose exec app php artisan make:controller ProduktuaController
docker compose exec app php artisan migrate
```

## S1: curl

Ikus [zuk-zeuk/curl-produktuak.md](zuk-zeuk/curl-produktuak.md).

## S2: zerrenda

### `app/Http/Controllers/OdooProduktuaController.php`

```php
<?php

namespace App\Http\Controllers;

use App\Services\Odoo\OdooClient;
use App\Services\Odoo\OdooException;
use Illuminate\View\View;

class OdooProduktuaController extends Controller
{
    // GET /produktuak: Odoo-ko produktuen zerrenda.
    public function index(OdooClient $odoo): View
    {
        try {
            $produktuak = $odoo->searchRead('product.product', [], ['name', 'default_code', 'list_price']);
        } catch (OdooException $e) {
            report($e);

            return view('produktuak.index', [
                'produktuak' => [],
                'errorea' => 'Ezin izan dira produktuak Odoo-tik kargatu. Saiatu berriro geroago.',
            ]);
        }

        return view('produktuak.index', ['produktuak' => $produktuak]);
    }
}
```

### `resources/views/produktuak/index.blade.php`

```blade
@extends('layouts.app')

@section('izenburua', 'Odoo-ko produktuak')

@section('edukia')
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

## S3: sortu

### Migrazioa: `create_produktuak_table`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('produktuak', function (Blueprint $table) {
            $table->id();
            $table->string('izena');
            $table->string('erreferentzia')->unique(); // Odoo-ko default_code
            $table->decimal('prezioa', 10, 2);
            $table->unsignedBigInteger('odoo_id')->nullable()->unique(); // product.product-en id-a
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('produktuak');
    }
};
```

### `app/Models/Produktua.php`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Produktua extends Model
{
    protected $table = 'produktuak';

    protected $fillable = ['izena', 'erreferentzia', 'prezioa', 'odoo_id'];
}
```

### `app/Http/Requests/GordeProduktuaRequest.php`

```php
<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GordeProduktuaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'izena' => ['required', 'string', 'max:255'],
            'erreferentzia' => ['required', 'string', 'max:50', 'unique:produktuak,erreferentzia'],
            'prezioa' => ['required', 'numeric', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'izena.required' => 'Izena derrigorrezkoa da.',
            'erreferentzia.required' => 'Erreferentzia derrigorrezkoa da.',
            'erreferentzia.unique' => 'Erreferentzia hori duen produktu bat badago jada.',
            'prezioa.required' => 'Prezioa derrigorrezkoa da.',
            'prezioa.numeric' => 'Prezioak zenbaki bat izan behar du.',
            'prezioa.min' => 'Prezioa ezin da negatiboa izan.',
        ];
    }
}
```

### `app/Http/Controllers/ProduktuaController.php`

```php
<?php

namespace App\Http\Controllers;

use App\Http\Requests\GordeProduktuaRequest;
use App\Models\Produktua;
use App\Services\Odoo\OdooClient;
use App\Services\Odoo\OdooException;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ProduktuaController extends Controller
{
    // GET /produktuak/sortu: formularioa.
    public function create(): View
    {
        return view('produktuak.create');
    }

    // POST /produktuak: produktua Odoo-n sortu eta lokalean gorde.
    public function store(GordeProduktuaRequest $request, OdooClient $odoo): RedirectResponse
    {
        $datuak = $request->validated();

        try {
            $odooId = $odoo->create('product.product', [
                'name' => $datuak['izena'],
                'default_code' => $datuak['erreferentzia'],
                'list_price' => (float) $datuak['prezioa'],
            ]);
        } catch (OdooException $e) {
            report($e);

            return back()
                ->withInput()
                ->with('errorea', 'Ezin izan da produktua Odoo-n sortu. Saiatu berriro geroago.');
        }

        Produktua::updateOrCreate(
            ['erreferentzia' => $datuak['erreferentzia']],
            [
                'izena' => $datuak['izena'],
                'prezioa' => $datuak['prezioa'],
                'odoo_id' => $odooId,
            ],
        );

        return redirect()
            ->route('produktuak.index')
            ->with('arrakasta', "{$datuak['izena']} produktua sortu da (Odoo id: {$odooId}).");
    }
}
```

### `resources/views/produktuak/create.blade.php`

```blade
@extends('layouts.app')

@section('izenburua', 'Produktu berria')

@section('edukia')
    @if (session('errorea'))
        <p class="errorea">{{ session('errorea') }}</p>
    @endif

    <form method="POST" action="{{ route('produktuak.store') }}">
        @csrf

        <p>
            <label for="izena">Izena</label><br>
            <input type="text" id="izena" name="izena" value="{{ old('izena') }}">
            @error('izena') <br><span class="eremu-errorea">{{ $message }}</span> @enderror
        </p>

        <p>
            <label for="erreferentzia">Erreferentzia</label><br>
            <input type="text" id="erreferentzia" name="erreferentzia" value="{{ old('erreferentzia') }}">
            @error('erreferentzia') <br><span class="eremu-errorea">{{ $message }}</span> @enderror
        </p>

        <p>
            <label for="prezioa">Prezioa (€)</label><br>
            <input type="number" step="0.01" min="0" id="prezioa" name="prezioa" value="{{ old('prezioa') }}">
            @error('prezioa') <br><span class="eremu-errorea">{{ $message }}</span> @enderror
        </p>

        <button type="submit">Gorde</button>
    </form>
@endsection
```

### `routes/web.php` (gehitutako lerroak)

```php
use App\Http\Controllers\OdooProduktuaController;
use App\Http\Controllers\ProduktuaController;

// Zuk zeuk: produktuak
Route::get('/produktuak', [OdooProduktuaController::class, 'index'])->name('produktuak.index');
Route::get('/produktuak/sortu', [ProduktuaController::class, 'create'])->name('produktuak.create');
Route::post('/produktuak', [ProduktuaController::class, 'store'])->name('produktuak.store');
```

### `resources/views/layouts/app.blade.php` (nabigazioan)

```blade
        <a href="{{ route('produktuak.index') }}">Produktuak</a>
        <a href="{{ route('produktuak.create') }}">Produktu berria</a>
```

## Egiaztapena

```
curl search_read (limit 5)          → Local Delivery (Delivery_010, 10.0), Corner Desk Right Sit (E-COM06, 147.0)...
curl list_price > 100               → Corner Desk Right Sit 147, Large Cabinet 320, Cabinet with Doors 140...
curl search_count                   → 44
curl "fields": ["prezioa"]          → 500 "Invalid field 'prezioa' on 'product.product'"

migrate                             → create_produktuak_table DONE
/produktuak                         → HTTP 200, 45 <tr> (goiburua + 44), "10,00 €"

Formularioa (saio-cookie + CSRF):
1) "Sarrera orokorra" / SARRERA-01 / 12.50 → "Sarrera orokorra produktua sortu da (Odoo id: 53)."
   Odoo-n: {"id":53,"name":"Sarrera orokorra","default_code":"SARRERA-01","list_price":12.5,"type":"consu"}
           product_tmpl_id: [35, "[SARRERA-01] Sarrera orokorra"]
2) SARRERA-01 berriro                → "Erreferentzia hori duen produktu bat badago jada."
3) prezioa -3 / "abc"                → "Prezioa ezin da negatiboa izan." / "Prezioak zenbaki bat izan behar du."
4) docker compose stop odoo + "Abono" → "Ezin izan da produktua Odoo-n sortu..." eta lokalean ez da gorde
   (produktuak taulan SARRERA-01 bakarrik)
```

## Ikasleen akats posibleak

- **`price` eremua ez dago** `product.product`-en; salmenta-prezioa `list_price` da
  (`price` eskatuz gero: 500 "Invalid field"). `/doc` orrian begiratu.
- **`type`** derrigorrezkoa da Odoo-n, baina lehenetsitako balioa du (`consu`); ez da bidali behar.
- **Prezioa string gisa** iristen da formulariotik ("12.50"); Odoo-ra `(float)` bidaltzen dugu.
- **`decimal`** zutabeak string itzultzen du Eloquent-en (`"12.50"`).
- **`product.template` vs `product.product`**: Odoo-n produktu bakoitzak txantiloi bat du;
  `product.product` sortzean txantiloia automatikoki sortzen da (`product_tmpl_id`).
