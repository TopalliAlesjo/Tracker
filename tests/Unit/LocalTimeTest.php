<?php

use App\Support\LocalTime;
use Illuminate\Support\Carbon;

it('mostra le ore nel fuso configurato, anche con l\'ora legale', function () {
    expect(LocalTime::format(Carbon::parse('2026-11-08 19:41', 'UTC')))->toBe('08/11/2026 20:41')
        ->and(LocalTime::format(Carbon::parse('2026-07-01 10:00', 'UTC'), 'H:i'))->toBe('12:00')
        ->and(LocalTime::format(null))->toBeNull();
});

it('non modifica la data originale', function () {
    $date = Carbon::parse('2026-11-08 19:41', 'UTC');
    LocalTime::format($date);

    expect($date->timezoneName)->toBe('UTC');
});
