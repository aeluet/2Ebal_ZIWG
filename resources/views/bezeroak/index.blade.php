@extends('layouts.app')

@section('izenburua', 'Bezeroak')

@section('edukia')
    @if (session('errorea'))
        <p class="errorea">{{ session('errorea') }}</p>
    @endif

    <p><a href="{{ route('bezeroak.create') }}">+ Bezero berria</a></p>

    <table>
        <thead>
            <tr>
                <th>Izena</th>
                <th>Emaila</th>
                <th>Egoera</th>
                <th>Odoo id</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($bezeroak as $bezeroa)
                <tr>
                    <td>{{ $bezeroa->izena }}</td>
                    <td>{{ $bezeroa->emaila }}</td>
                    <td class="egoera-{{ $bezeroa->egoera }}">{{ $bezeroa->egoera }}</td>
                    <td>{{ $bezeroa->odoo_id ?? '—' }}</td>
                    <td>
                        {{-- Botoia huts egoeran dauden bezeroetan bakarrik --}}
                        @if ($bezeroa->egoera === \App\Models\Bezeroa::HUTS)
                            <form method="POST" action="{{ route('bezeroak.berriz-saiatu', $bezeroa) }}">
                                @csrf
                                <button type="submit">Berriz saiatu</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5">Ez dago bezerorik.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
