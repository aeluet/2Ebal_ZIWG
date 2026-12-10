<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Odoo-ko partner-ak bezero lokaletara, 5 minuturo.
// withoutOverlapping(): aurrekoa oraindik martxan badago, ez abiarazi beste bat.
// Klasean everyMinute() erabili, emaitza azkar ikusteko.
Schedule::command('odoo:sinkronizatu-partnerrak')->everyFiveMinutes()->withoutOverlapping();

// Ilara eta scheduler-a elkarrekin: huts egindako bezeroak orduro berriro saiatu.
Schedule::command('bezeroak:berriz-saiatu')->hourly();

