<?php

use App\Enums\UserRole;
use App\Models\FamilyCard;
use App\Models\FamilyCardMember;
use App\Models\HouseholdUnit;
use App\Models\Mutation;
use App\Models\Person;
use App\Models\PersonDocument;
use App\Models\Resident;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/*
 * The permission matrix of spec §3, row by row. Columns: superuser, head, secretary, treasurer.
 * If you change a row here, change the spec table in the same commit.
 */
const ROLES = ['superuser', 'head', 'secretary', 'treasurer'];

function actor(string $role, bool $active = true): User
{
    return User::factory()->role(UserRole::from($role))->state(['is_active' => $active])->create();
}

function allowed(User $actor, string $ability, mixed $arguments): bool
{
    return Gate::forUser($actor)->allows($ability, $arguments);
}

dataset('record models', [
    'person' => Person::class,
    'family card' => FamilyCard::class,
    'family card member' => FamilyCardMember::class,
    'resident' => Resident::class,
    'household unit' => HouseholdUnit::class,
]);

it('lets every active role view records, reports and settings', function (string $role) {
    $user = actor($role);

    foreach ([Person::class, FamilyCard::class, Resident::class, HouseholdUnit::class, Mutation::class, PersonDocument::class] as $model) {
        expect(allowed($user, 'viewAny', $model))->toBeTrue($model);
    }

    expect(allowed($user, 'view', Setting::class))->toBeTrue()
        ->and(Gate::forUser($user)->allows('export-reports'))->toBeTrue();
})->with(ROLES);

it('lets superuser, head and secretary enter data, not the treasurer', function (string $role, bool $expected) {
    $user = actor($role);

    foreach ([Person::class, FamilyCard::class, FamilyCardMember::class, Resident::class, HouseholdUnit::class, Mutation::class, PersonDocument::class] as $model) {
        expect(allowed($user, 'create', $model))->toBe($expected, "create {$model}");
    }

    foreach ([Person::class, FamilyCard::class, FamilyCardMember::class, Resident::class, HouseholdUnit::class] as $model) {
        expect(allowed($user, 'update', $model))->toBe($expected, "update {$model}");
    }
})->with([['superuser', true], ['head', true], ['secretary', true], ['treasurer', false]]);

it('lets only head and superuser void mutations, merge persons, edit settings and read the audit log', function (string $role, bool $expected) {
    $user = actor($role);

    expect(allowed($user, 'void', Mutation::class))->toBe($expected)
        ->and(allowed($user, 'merge', Person::class))->toBe($expected)
        ->and(allowed($user, 'update', Setting::class))->toBe($expected)
        ->and(Gate::forUser($user)->allows('view-audit-log'))->toBe($expected)
        ->and(Gate::forUser($user)->allows('transfer-head'))->toBe($expected);
})->with([['superuser', true], ['head', true], ['secretary', false], ['treasurer', false]]);

it('keeps mutations and documents append-only for everyone', function (string $role) {
    $user = actor($role);

    foreach ([Mutation::class, PersonDocument::class] as $model) {
        expect(allowed($user, 'update', $model))->toBeFalse()
            ->and(allowed($user, 'delete', $model))->toBeFalse();
    }
})->with(ROLES);

it('lets only head and superuser tombstone records, and nobody hard-delete', function (string $role, bool $expected) {
    $user = actor($role);

    expect(allowed($user, 'delete', Person::class))->toBe($expected)
        ->and(allowed($user, 'forceDelete', Person::class))->toBeFalse();
})->with([['superuser', true], ['head', true], ['secretary', false], ['treasurer', false]]);

describe('account management', function () {
    it('lets the superuser manage every other account', function () {
        $superuser = actor('superuser');

        foreach (ROLES as $role) {
            $target = actor($role);
            expect(allowed($superuser, 'update', $target))->toBeTrue($role)
                ->and(allowed($superuser, 'deactivate', $target))->toBeTrue($role)
                ->and(allowed($superuser, 'resetPassword', $target))->toBeTrue($role)
                ->and(allowed($superuser, 'manageDevices', $target))->toBeTrue($role)
                ->and(allowed($superuser, 'create', [User::class, UserRole::from($role)]))->toBeTrue($role);
        }
    });

    it('lets the head manage secretaries and treasurers only', function () {
        $head = actor('head');

        foreach (['secretary', 'treasurer'] as $role) {
            expect(allowed($head, 'update', actor($role)))->toBeTrue($role)
                ->and(allowed($head, 'resetPassword', actor($role)))->toBeTrue($role)
                ->and(allowed($head, 'create', [User::class, UserRole::from($role)]))->toBeTrue($role);
        }

        // The policy looks at the target's role only; an inactive head avoids a second active one.
        foreach (['superuser', 'head'] as $role) {
            $target = actor($role, active: $role !== 'head');

            expect(allowed($head, 'update', $target))->toBeFalse($role)
                ->and(allowed($head, 'resetPassword', $target))->toBeFalse($role)
                ->and(allowed($head, 'create', [User::class, UserRole::from($role)]))->toBeFalse($role);
        }

        // A head cannot promote someone to a role they may not create.
        expect(allowed($head, 'assignRole', [actor('secretary'), UserRole::Head]))->toBeFalse()
            ->and(allowed($head, 'assignRole', [actor('secretary'), UserRole::Treasurer]))->toBeTrue();
    });

    it('gives secretary and treasurer no account management at all', function (string $role) {
        $user = actor($role);

        expect(allowed($user, 'viewAny', User::class))->toBeFalse()
            ->and(allowed($user, 'create', [User::class, UserRole::Treasurer]))->toBeFalse()
            ->and(allowed($user, 'update', actor('treasurer')))->toBeFalse()
            ->and(allowed($user, 'resetPassword', actor('treasurer')))->toBeFalse();
    })->with(['secretary', 'treasurer']);

    it('never lets anyone deactivate, reset or edit themselves through account management', function (string $role) {
        $user = actor($role);

        expect(allowed($user, 'update', $user))->toBeFalse()
            ->and(allowed($user, 'deactivate', $user))->toBeFalse()
            ->and(allowed($user, 'resetPassword', $user))->toBeFalse()
            ->and(allowed($user, 'view', $user))->toBeTrue();
    })->with(ROLES);

    it('lets administrators revoke their own devices (lost phone) but not other users\' unless they manage them', function () {
        $head = actor('head');

        expect(allowed($head, 'manageDevices', $head))->toBeTrue()
            ->and(allowed($head, 'manageDevices', actor('secretary')))->toBeTrue()
            ->and(allowed($head, 'manageDevices', actor('superuser')))->toBeFalse()
            ->and(allowed(actor('secretary'), 'manageDevices', actor('secretary')))->toBeFalse();
    });

    it('never allows deleting an account', function () {
        expect(allowed(actor('superuser'), 'delete', actor('secretary')))->toBeFalse();
    });
});

it('denies everything to an inactive user, whatever the role', function (string $role) {
    $user = actor($role, active: false);

    expect(allowed($user, 'viewAny', Person::class))->toBeFalse()
        ->and(allowed($user, 'create', Person::class))->toBeFalse()
        ->and(allowed($user, 'view', Setting::class))->toBeFalse()
        ->and(allowed($user, 'viewAny', User::class))->toBeFalse()
        ->and(Gate::forUser($user)->allows('export-reports'))->toBeFalse()
        ->and(Gate::forUser($user)->allows('view-audit-log'))->toBeFalse()
        ->and(Gate::forUser($user)->allows('transfer-head'))->toBeFalse();
})->with(ROLES);
