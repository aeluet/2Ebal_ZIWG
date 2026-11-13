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
