<?php

use App\Authorization\Models\AccessControlEntry;
use App\Authorization\Models\AccessPolicy;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\Support\Abac\AuthorizationScanner;
use Tests\Support\Abac\DocumentController;
use Tests\Support\Abac\UnguardedController;

// Architecture rules for access control (ASVS 8.2.1/8.2.2, OWASP "validate the
// permissions on every request"). They run with every test run, so in the Stop
// hook and CI.

it('every controller action authorizes (can middleware, Gate/authorize/can call, whereAccessible, or a FormRequest that authorizes)', function () {
    /** @var list<string> $allow */
    $allow = (array) config('abac.arch.allow_without_authorization', []);
    $violations = (new AuthorizationScanner)->violations(Route::getRoutes()->getRoutes(), $allow);

    expect($violations)->toBe([], "Controller actions without an authorization call:\n".implode("\n", $violations));
});

it('the scanner flags an action without authorization and passes one with it', function () {
    $make = fn (string $uri, string $action) => (new RoutingRoute(['GET'], $uri, ['uses' => $action, 'controller' => $action]))
        ->setRouter(app('router'))->setContainer(app());
    $routes = [
        $make('docs/{document}', DocumentController::class.'@show'),
        $make('leak/{document}', UnguardedController::class.'@show'),
        $make('guarded/{document}', UnguardedController::class.'@show')->middleware('can:view,document'),
    ];

    $violations = (new AuthorizationScanner)->violations($routes, [], ['Tests\\Support\\Abac\\']);

    expect($violations)->toBe(['GET|HEAD leak/{document} -> '.UnguardedController::class.'@show']);
});

arch('the access-control module never evaluates code')
    ->expect('App\Authorization')
    ->not->toUse(['eval', 'create_function', 'assert', 'unserialize', 'call_user_func', 'call_user_func_array', 'extract']);

arch('the access-control module uses strict types')
    ->expect('App\Authorization')
    ->toUseStrictTypes();

arch('controllers do not query ACL tables directly (use AccessControl)')
    ->expect('App\Http\Controllers')
    ->not->toUse([AccessControlEntry::class, AccessPolicy::class]);
