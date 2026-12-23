<?php

use App\Support\Color;

it('normalizza i colori esadecimali', function (string $input, ?string $expected) {
    expect(Color::normalize($input))->toBe($expected);
})->with([
    ['#AABBCC', '#aabbcc'],
    ['aabbcc', '#aabbcc'],
    ['#abc', '#aabbcc'],
    [' #00FF00 ', '#00ff00'],
    ['deepskyblue', null],
    ['#12345', null],
    ['', null],
]);

it('sceglie il testo più leggibile sullo sfondo', function (string $background, string $text) {
    expect(Color::readableTextOn($background))->toBe($text);
})->with([
    ['#ffffff', '#000000'],
    ['#ffe118', '#000000'],
    ['#0060a0', '#ffffff'],
    ['#000000', '#ffffff'],
]);
