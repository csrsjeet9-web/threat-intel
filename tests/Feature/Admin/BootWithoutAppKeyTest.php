<?php

use Illuminate\Support\Facades\Process;

it('boots without an APP_KEY so composer install can run package:discover on a fresh clone', function () {
    $result = Process::path(base_path())
        ->env(['APP_KEY' => ''])
        ->timeout(60)
        ->run([PHP_BINARY, 'artisan', 'package:discover', '--no-ansi']);

    expect($result->exitCode())->toBe(0, $result->output().$result->errorOutput());
});
