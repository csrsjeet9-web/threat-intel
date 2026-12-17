<?php

use App\Admin\Filament\Pages\SystemStatus;
use App\Admin\Monitoring\SystemInfo;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;
use Tests\Support\Admin\AdminFixtures;

/*
 * Parallel test workers share storage/. With the file maintenance driver, a test that
 * turns maintenance mode on writes storage/framework/down, and every other worker answers
 * 503 until it is removed. That flaked unrelated HTTP tests, e.g. BreachedPasswordTest
 * "rejects a breached password on registration" ("Session is missing expected key [errors]").
 */

it('keeps maintenance mode inside the test instead of a down file shared with parallel workers', function () {
    AdminFixtures::boot();
    $super = AdminFixtures::signIn(AdminFixtures::admin('super-admin'));

    try {
        Livewire::test(SystemStatus::class)
            ->callAction('maintenanceOn', ['reason' => 'Isolation check'])
            ->assertHasNoActionErrors();

        expect(app()->isDownForMaintenance())->toBeTrue()
            ->and(storage_path('framework/down'))->not->toBeFile();

        app(SystemInfo::class)->disableMaintenance($super, 'Isolation check done');
    } finally {
        Artisan::call('up');
    }

    expect(app()->isDownForMaintenance())->toBeFalse();
});
