<?php

use App\Authorization\Abilities;
use App\Authorization\AccessControl;
use App\Authorization\Decision;
use App\Authorization\Models\AccessGroup;
use App\Authorization\PolicyDecisionPoint;
use App\Authorization\PolicyRepository;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\Support\Abac\AbacFixtures;
use Tests\Support\Abac\Document;

uses(RefreshDatabase::class);

beforeEach(fn () => AbacFixtures::boot());

it('routes $user->can() through the engine', function () {
    $owner = AbacFixtures::user();
    $other = AbacFixtures::user();
    $doc = AbacFixtures::document($owner);

    expect($owner->can('update', $doc))->toBeTrue()
        ->and($other->can('update', $doc))->toBeFalse()
        ->and($other->cannot('view', $doc))->toBeTrue();
});

it('routes Blade @can through the engine', function () {
    $owner = AbacFixtures::user();
    $doc = AbacFixtures::document($owner);
    $template = "@can('delete', \$doc)\nyes\n@else\nno\n@endcan";

    $this->actingAs($owner);
    expect(trim(Blade::render($template, ['doc' => $doc])))->toBe('yes');

    $this->actingAs(AbacFixtures::user());
    expect(trim(Blade::render($template, ['doc' => $doc])))->toBe('no');
});

it('makes Gate::authorize throw a 404 for a denied record', function () {
    $doc = AbacFixtures::document(AbacFixtures::user());
    $this->actingAs(AbacFixtures::user());

    try {
        Gate::authorize('view', $doc);
        $this->fail('expected an AuthorizationException');
    } catch (AuthorizationException $e) {
        expect($e->status())->toBe(404);
    }
});

it('can deny with 403 instead when configured', function () {
    config(['abac.gate.deny_as_not_found' => false]);
    $doc = AbacFixtures::document(AbacFixtures::user());

    expect(Gate::forUser(AbacFixtures::user())->inspect('view', $doc)->status())->toBeNull()
        ->and(Gate::forUser(AbacFixtures::user())->inspect('view', $doc)->denied())->toBeTrue();
});

it('denies guests by default', function () {
    $doc = AbacFixtures::document(AbacFixtures::user());

    expect(Gate::allows('view', $doc))->toBeFalse();
});

it('decides type-level abilities such as create from given attributes', function () {
    config(['abac.policies' => [[
        'key' => 'editors-create', 'effect' => 'allow', 'actions' => ['create'], 'resource_type' => 'document',
        'condition' => ['all' => [
            ['contains' => [['attr' => 'subject.roles'], 'editor']],
            ['ne' => [['attr' => 'resource.classification'], 'secret']],
        ]],
    ]]]);
    app(PolicyRepository::class)->flush();
    $editor = AbacFixtures::user();
    $group = AccessGroup::query()->create(['tenant_id' => 1, 'kind' => 'role', 'slug' => 'editor', 'name' => 'Editor']);
    app(AccessControl::class)->addMember($group, $editor);

    expect($editor->can('create', Document::class))->toBeTrue()
        ->and($editor->can('create', [Document::class, ['classification' => 'secret']]))->toBeFalse()
        ->and(AbacFixtures::user()->can('create', Document::class))->toBeFalse()
        // Creating in another tenant is a tenant mismatch, whatever the role.
        ->and($editor->can('create', [Document::class, ['tenant_id' => 2]]))->toBeFalse();
});

it('leaves abilities on other models to normal gates', function () {
    Gate::define('see-dashboard', fn ($user) => true);

    expect(AbacFixtures::user()->can('see-dashboard'))->toBeTrue();
});

it('returns reasons and matched rule ids from the PDP', function () {
    $owner = AbacFixtures::user();
    $doc = AbacFixtures::document($owner);
    $decision = app(PolicyDecisionPoint::class)->decide($owner, 'update', $doc);

    expect($decision->reason)->toBe(Decision::POLICY_ALLOW)
        ->and($decision->matched)->toBe(['policy:owner-full-access@v1']);
});

it('builds ability maps for Inertia props without extra queries per row', function () {
    $owner = AbacFixtures::user();
    $docs = collect(range(1, 10))->map(fn () => AbacFixtures::document($owner));
    $docs->push(AbacFixtures::document(AbacFixtures::user()));
    app(PolicyDecisionPoint::class)->flush();

    DB::enableQueryLog();
    $map = app(Abilities::class)->forMany($owner, $docs, ['update', 'delete']);
    $queries = count(DB::getQueryLog());

    expect($map[(string) $docs[0]->id])->toBe(['update' => true, 'delete' => true])
        ->and($map[(string) $docs[10]->id])->toBe(['update' => false, 'delete' => false])
        ->and($queries)->toBeLessThanOrEqual(3);
});
