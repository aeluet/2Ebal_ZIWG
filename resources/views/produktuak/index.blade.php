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
