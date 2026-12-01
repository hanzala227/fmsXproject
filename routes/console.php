<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Auto-refresh all active (non-delivered) container trackings from ShipmentBeat every 4 hours.
// Keeps DB status reasonably fresh for the carrier tracking drawer without hammering the paid API.
Schedule::command('tracking:poll-active --limit=50 --hours=4')
    ->everyFourHours()
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/tracking-poll.log'));
