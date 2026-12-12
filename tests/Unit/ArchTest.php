<?php

use Illuminate\Database\Eloquent\Model;

// claude-kit architecture tests: rules that must hold everywhere, checked on every
// test run (and so by the Stop hook and CI), instead of being prose in CLAUDE.md.
// Add project rules here, e.g. "controllers do not use DB directly".

arch('no debugging helpers left in app code')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'die'])
    ->not->toBeUsed();

arch('env() is only called from config files')
    ->expect('env')
    ->not->toBeUsed();

arch('PHP preset: no deprecated or unsafe PHP functions')
    ->preset()->php();

arch('security preset: no eval, exec, md5, unserialize, etc.')
    ->preset()->security();

arch('models extend Eloquent Model')
    ->expect('App\Models')
    ->toExtend(Model::class);

arch('controllers are suffixed Controller')
    ->expect('App\Http\Controllers')
    ->toHaveSuffix('Controller');

arch('form requests are suffixed Request')
    ->expect('App\Http\Requests')
    ->toHaveSuffix('Request');

arch('policies are suffixed Policy')
    ->expect('App\Policies')
    ->toHaveSuffix('Policy');
