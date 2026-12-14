<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Features;
use Livewire\Livewire;

/*
 * The HIBP range API is faked in Tests\TestCase: passwords listed in
 * $this->breachedPasswords come back in the k-anonymity range response.
 */

it('rejects a breached password on the security settings page', function () {
    $this->breachedPasswords = ['correct-horse-battery-staple'];
    $user = User::factory()->create(['password' => Hash::make('password')]);

    Livewire::actingAs($user)
        ->test('pages::settings.security')
        ->set('current_password', 'password')
        ->set('password', 'correct-horse-battery-staple')
        ->set('password_confirmation', 'correct-horse-battery-staple')
        ->call('updatePassword')
        ->assertHasErrors(['password' => 'The given password has appeared in a data leak. Please choose a different password.']);

    expect(Hash::check('password', $user->refresh()->password))->toBeTrue();
});

it('rejects a breached password on registration', function () {
    $this->skipUnlessFortifyHas(Features::registration());
    $this->breachedPasswords = ['correct-horse-battery-staple'];

    $this->post(route('register.store'), [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'password' => 'correct-horse-battery-staple',
        'password_confirmation' => 'correct-horse-battery-staple',
    ])->assertSessionHasErrors(['password' => 'The given password has appeared in a data leak. Please choose a different password.']);

    $this->assertGuest();
});
