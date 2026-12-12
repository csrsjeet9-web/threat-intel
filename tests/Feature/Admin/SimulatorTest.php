<?php

use App\Admin\AccessControl\Simulator;
use App\Admin\Authorization\AdminArea;
use App\Admin\Filament\Pages\PolicySimulator;
use App\Authorization\AccessControl;
use App\Authorization\PolicyDecisionPoint;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\Abac\AbacFixtures;
use Tests\Support\Abac\Document;
use Tests\Support\Admin\AdminFixtures;

uses(RefreshDatabase::class);

beforeEach(function () {
    AdminFixtures::boot();
    Relation::morphMap(['document' => Document::class]);
    $this->owner = AdminFixtures::user();
    $this->other = AdminFixtures::user();
    $this->foreign = AdminFixtures::user(tenant: 2);
    $this->doc = AbacFixtures::document($this->owner);
    app(AccessControl::class)->grant($this->doc, 'user', $this->other->id, ['view'], null, 'shared');
});

it('returns exactly the decision of the policy decision point', function () {
    $simulator = app(Simulator::class);
    $pdp = app(PolicyDecisionPoint::class);
    $cases = [
        [$this->owner, 'update'], [$this->other, 'view'], [$this->other, 'update'], [$this->foreign, 'view'],
    ];
    foreach ($cases as [$subject, $action]) {
        $explained = $simulator->explain($subject, $action, 'document', (string) $this->doc->id);
        $pdp->flush();
        expect($explained['decision']->toArray())->toBe($pdp->decide($subject, $action, $this->doc)->toArray());
    }

    expect($simulator->explain($this->foreign, 'view', 'document', (string) $this->doc->id)['tenant_guard'])->toBeFalse();
});

it('matches the PDP for type-level and admin-panel checks too', function () {
    $support = AdminFixtures::admin('support');
    $simulator = app(Simulator::class);
    $pdp = app(PolicyDecisionPoint::class);

    foreach ([0, 2] as $mfa) {
        request()->attributes->set('abac.mfa_level', $mfa);
        $expected = $pdp->check($support, 'users.view', new AdminArea(null, ['tenant_id' => 1]))->toArray();
        request()->attributes->remove('abac.mfa_level');
        expect($simulator->explain($support, 'users.view', 'admin-panel', null, ['tenant_id' => 1], $mfa)['decision']->toArray())->toBe($expected);
    }
    expect($simulator->explain($support, 'users.view', 'admin-panel', null, [], 0)['decision']->reason)->toBe('policy_deny');
});

it('lists applicable policies with their match result and the ACL entries', function () {
    $explained = app(Simulator::class)->explain($this->other, 'view', 'document', (string) $this->doc->id);

    expect($explained['decision']->allowed)->toBeTrue()
        ->and(collect($explained['policies'])->firstWhere('id', 'policy:owner-full-access@v1')['matched'])->toBeFalse()
        ->and($explained['acl'][0]['principal'])->toBe('user:'.$this->other->id);
});

it('shows the explanation on the simulator page', function () {
    AdminFixtures::signIn(AdminFixtures::admin('security-admin'));

    Livewire::test(PolicySimulator::class)
        ->fillForm(['subject_id' => $this->owner->id, 'action' => 'delete', 'resource_type' => 'document', 'resource_id' => (string) $this->doc->id])
        ->call('simulate')
        ->assertSet('result.decision.allowed', true)
        ->assertSee('policy:owner-full-access@v1');
});
