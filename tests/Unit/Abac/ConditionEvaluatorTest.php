<?php

use App\Authorization\Conditions\ConditionEvaluator;
use App\Authorization\Exceptions\InvalidCondition;

function abacCtx(array $subject = [], array $resource = [], array $env = [], string $action = 'view'): array
{
    return ['subject' => $subject, 'resource' => $resource, 'env' => $env, 'action' => $action];
}

function abacAttr(string $path): array
{
    return ['attr' => $path];
}

beforeEach(function () {
    $this->eval = new ConditionEvaluator;
});

it('treats literal true and false as always and never', function () {
    expect($this->eval->evaluate(true, abacCtx()))->toBeTrue()
        ->and($this->eval->evaluate(false, abacCtx()))->toBeFalse();
});

it('resolves attribute references across subject, resource, env and action', function () {
    $ctx = abacCtx(['id' => 7, 'roles' => ['editor']], ['owner_id' => 7], ['mfa_level' => 2], 'update');

    expect($this->eval->evaluate(['eq' => [abacAttr('resource.owner_id'), abacAttr('subject.id')]], $ctx))->toBeTrue()
        ->and($this->eval->evaluate(['eq' => [abacAttr('action'), 'update']], $ctx))->toBeTrue()
        ->and($this->eval->evaluate(['gte' => [abacAttr('env.mfa_level'), 2]], $ctx))->toBeTrue()
        ->and($this->eval->evaluate(['contains' => [abacAttr('subject.roles'), 'editor']], $ctx))->toBeTrue();
});

it('evaluates every comparison operator', function (array $condition, bool $expected) {
    $ctx = abacCtx(
        ['id' => 5, 'clearance' => 2, 'roles' => ['editor', 'viewer'], 'department' => 'finance'],
        ['owner_id' => 5, 'classification' => 'internal', 'amount' => 1500, 'title' => 'Q3 budget', 'created' => '2026-11-01 10:00:00'],
        ['ip' => '10.1.2.3', 'time' => '09:30'],
    );
    expect($this->eval->evaluate($condition, $ctx))->toBe($expected);
})->with([
    'eq true' => [['eq' => [abacAttr('resource.owner_id'), 5]], true],
    'eq false' => [['eq' => [abacAttr('resource.owner_id'), 6]], false],
    'ne' => [['ne' => [abacAttr('resource.classification'), 'secret']], true],
    'in' => [['in' => [abacAttr('resource.classification'), ['internal', 'public']]], true],
    'in miss' => [['in' => [abacAttr('resource.classification'), ['secret']]], false],
    'not_in' => [['not_in' => [abacAttr('subject.department'), ['hr', 'legal']]], true],
    'gt' => [['gt' => [abacAttr('resource.amount'), 1000]], true],
    'gte equal' => [['gte' => [abacAttr('subject.clearance'), 2]], true],
    'lt' => [['lt' => [abacAttr('subject.clearance'), 2]], false],
    'lte' => [['lte' => [abacAttr('resource.amount'), 1500]], true],
    'between numbers' => [['between' => [abacAttr('resource.amount'), 1000, 2000]], true],
    'between outside' => [['between' => [abacAttr('resource.amount'), 1, 10]], false],
    'between times' => [['between' => [abacAttr('env.time'), '09:00', '17:00']], true],
    'between datetimes' => [['between' => [abacAttr('resource.created'), '2026-10-01 00:00:00', '2026-12-01 00:00:00']], true],
    'contains list' => [['contains' => [abacAttr('subject.roles'), 'viewer']], true],
    'contains string' => [['contains' => [abacAttr('resource.title'), 'budget']], true],
    'exists' => [['exists' => [abacAttr('resource.owner_id')]], true],
    'exists missing' => [['exists' => [abacAttr('resource.nope')]], false],
    'ip_in cidr' => [['ip_in' => [abacAttr('env.ip'), ['10.0.0.0/8']]], true],
    'ip_in outside' => [['ip_in' => [abacAttr('env.ip'), '192.168.0.0/16']], false],
]);

it('combines with all, any and not', function () {
    $ctx = abacCtx(['clearance' => 1], ['classification' => 'secret']);
    $condition = ['all' => [
        ['eq' => [abacAttr('resource.classification'), 'secret']],
        ['not' => ['gte' => [abacAttr('subject.clearance'), 3]]],
        ['any' => [false, ['lt' => [abacAttr('subject.clearance'), 2]]]],
    ]];

    expect($this->eval->evaluate($condition, $ctx))->toBeTrue();
});

it('never juggles types (ASVS 15.3.5)', function (mixed $left, mixed $right, bool $expected) {
    expect($this->eval->evaluate(['eq' => [$left, $right]], abacCtx()))->toBe($expected);
})->with([
    'string vs zero' => ['abc', 0, false],
    'scientific string vs int' => ['1e1', 10, false],
    'null vs empty string' => [null, '', false],
    'null never equals null' => [null, null, false],
    'false vs zero' => [false, 0, false],
    'true vs one' => [true, 1, false],
    'leading zero id' => ['05', 5, false],
    'digit string vs int id' => ['5', 5, true],
]);

it('treats a missing attribute as null and so as no match', function () {
    $ctx = abacCtx([], []);

    expect($this->eval->evaluate(['eq' => [abacAttr('resource.owner_id'), abacAttr('subject.id')]], $ctx))->toBeFalse()
        ->and($this->eval->evaluate(['gt' => [abacAttr('subject.clearance'), 0]], $ctx))->toBeFalse()
        ->and($this->eval->evaluate(['in' => [abacAttr('subject.department'), ['a']]], $ctx))->toBeFalse();
});

it('refuses ordering between a number and a non-numeric string', function () {
    expect($this->eval->evaluate(['gt' => ['abc', 1]], abacCtx()))->toBeFalse()
        ->and($this->eval->evaluate(['lt' => ['abc', 1]], abacCtx()))->toBeFalse();
});

it('rejects malformed conditions instead of guessing', function (mixed $condition) {
    $this->eval->evaluate($condition, abacCtx());
})->with([
    'php code string' => ['return true;'],
    'unknown operator' => [['regex' => [abacAttr('subject.id'), '/.*/']]],
    'two operators in one node' => [['eq' => [1, 1], 'ne' => [1, 2]]],
    'wrong arity' => [['eq' => [1]]],
    'empty all' => [['all' => []]],
    'bad attribute root' => [['eq' => [abacAttr('request.input'), 1]]],
    'attribute with code' => [['eq' => [abacAttr('subject.id; drop table'), 1]]],
    'object literal operand' => [['eq' => [['foo' => 'bar'], 1]]],
    'nested list operand' => [['in' => [1, [[1, 2]]]]],
    'list instead of node' => [[['eq' => [1, 1]]]],
])->throws(InvalidCondition::class);

it('limits nesting depth', function () {
    $condition = ['eq' => [1, 1]];
    for ($i = 0; $i < ConditionEvaluator::MAX_DEPTH + 2; $i++) {
        $condition = ['not' => $condition];
    }
    $this->eval->evaluate($condition, abacCtx());
})->throws(InvalidCondition::class, 'nested deeper');

it('does not hide a malformed branch behind a matching one in any', function () {
    $this->eval->evaluate(['any' => [true, ['bogus' => [1]]]], abacCtx());
})->throws(InvalidCondition::class);

it('normalizes enums and dates from models', function () {
    $ctx = abacCtx([], ['created' => new DateTimeImmutable('2026-11-22 08:00:00')]);

    expect($this->eval->evaluate(['eq' => [abacAttr('resource.created'), '2026-11-22 08:00:00']], $ctx))->toBeTrue();
});

it('never matches null against null in any comparison (only is_null tests for absence)', function (array $condition, bool $expected) {
    // subject.tenant_id and resource.tenant_id are both unset here.
    expect($this->eval->evaluate($condition, abacCtx(['roles' => [null]], ['tags' => [null]])))->toBe($expected);
})->with([
    'eq two missing attributes' => [['eq' => [abacAttr('subject.tenant_id'), abacAttr('resource.tenant_id')]], false],
    'eq literal nulls' => [['eq' => [null, null]], false],
    'ne two missing attributes' => [['ne' => [abacAttr('subject.tenant_id'), abacAttr('resource.tenant_id')]], true],
    'in list holding null' => [['in' => [abacAttr('subject.tenant_id'), [null, 1]]], false],
    'not_in list holding null' => [['not_in' => [abacAttr('subject.tenant_id'), [null]]], true],
    'contains null in list' => [['contains' => [abacAttr('subject.roles'), null]], false],
    'contains missing in list holding null' => [['contains' => [abacAttr('resource.tags'), abacAttr('resource.nope')]], false],
    'gte nulls' => [['gte' => [null, null]], false],
    'between nulls' => [['between' => [null, null, null]], false],
    'is_null on missing' => [['is_null' => [abacAttr('subject.tenant_id')]], true],
    'is_null on set' => [['is_null' => [abacAttr('subject.roles')]], false],
]);

it('exposes null-strict equality for callers such as the tenant guard', function () {
    expect(ConditionEvaluator::same(null, null))->toBeFalse()
        ->and(ConditionEvaluator::same(1, '1'))->toBeTrue()
        ->and(ConditionEvaluator::in(null, [null]))->toBeFalse();
});
