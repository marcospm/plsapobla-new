<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Avisos automáticos del turno y del informe de fin de semana. En Wasmer los lanzan «avisos-turno» y «aviso-informe-semanal» de app.yaml.
Schedule::command('avisos:turno')->everyMinute()->withoutOverlapping();

// Avisos de AEMET para sa Pobla. En Wasmer los lanza «avisos-aemet» de app.yaml.
Schedule::command('avisos:aemet')->cron('10 5,17 * * *')->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
