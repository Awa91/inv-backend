<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

//Register the daily run

Schedule::command('privacy:prune-deletion-requests')
    ->dailyAt('02:00')
    ->withoutOverlapping()
    ->onOneServer();