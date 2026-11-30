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
