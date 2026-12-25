<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('simpus:kirim-notifikasi --jenis=semua')
    ->dailyAt((string) config('simpus.notifikasi.jam_jadwal_harian', '07:00'))
    ->timezone((string) config('simpus.sirkulasi.zona_waktu', 'Asia/Jakarta'))
    ->withoutOverlapping(30);
