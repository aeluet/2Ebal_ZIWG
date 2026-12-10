<x-mail::message>
# Kaixo, {{ $bezeroa->izena }}!

Eskerrik asko Bergarako Antzokiaren bezero egiteagatik. Zure datuak jaso ditugu:

- **Emaila:** {{ $bezeroa->emaila }}
- **Telefonoa:** {{ $bezeroa->telefonoa ?? '—' }}

Laster jasoko dituzu gure programazioaren berriak.

<x-mail::button :url="config('app.url')">
Ikusi programazioa
</x-mail::button>

Ondo izan,<br>
{{ config('app.name') }}
</x-mail::message>
