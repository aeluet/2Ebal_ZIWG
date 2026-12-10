@extends('layouts.app')

@section('izenburua', 'Bezeroak')

@section('edukia')
    <p><a href="{{ route('bezeroak.create') }}">+ Bezero berria</a></p>

    <table>
        <thead>
            <tr>
                <th>Izena</th>
                <th>Emaila</th>
                <th>Egoera</th>
                <th>Odoo id</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($bezeroak as $bezeroa)
                <tr>
                    <td>{{ $bezeroa->izena }}</td>
                    <td>{{ $bezeroa->emaila }}</td>
                    <td class="egoera-{{ $bezeroa->egoera }}">{{ $bezeroa->egoera }}</td>
                    <td>{{ $bezeroa->odoo_id ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="4">Ez dago bezerorik.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
