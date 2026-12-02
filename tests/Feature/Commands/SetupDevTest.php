<?php

use Illuminate\Support\Facades\Artisan;

test('menolak jalan di luar environment local', function () {
    app()->detectEnvironment(fn () => 'production');

    $hasil = Artisan::call('dev:setup');

    expect($hasil)->toBe(1)
        ->and(Artisan::output())->toContain('hanya untuk environment local');
});
