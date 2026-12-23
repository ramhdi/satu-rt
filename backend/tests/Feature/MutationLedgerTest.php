<?php

use App\Enums\MutationType;
use App\Enums\ResidentStatus;
use App\Models\Mutation;
use App\Support\Ledger\LedgerViolation;
use App\Support\Ledger\MutationLedger;
use App\Support\Ledger\ResidentState;

/** An unsaved mutation; `$revision` stands in for the arrival order the database would assign. */
function ledMutation(string $type, string $date, ?string $unit = null, int $revision = 0): Mutation
{
    $mutation = new Mutation(['type' => $type, 'occurred_on' => $date, 'to_household_unit_id' => $unit]);
    $mutation->setAttribute('sync_revision', $revision);

    return $mutation;
}

/** Every status a resident can be in, as the sequence that leads there. */
function ledHistory(?string $status): array
{
    return match ($status) {
        null => [],
        'active' => [ledMutation('initial', '2027-01-01', 'A', 1)],
        'moved_out' => [ledMutation('initial', '2027-01-01', 'A', 1), ledMutation('move_out', '2027-02-01', null, 2)],
        'deceased' => [ledMutation('initial', '2027-01-01', 'A', 1), ledMutation('death', '2027-02-01', null, 2)],
    };
}

it('allows exactly the transitions of the state machine', function (?string $status, string $type, bool $allowed) {
    $history = ledHistory($status);
    $next = ledMutation($type, '2027-03-01', 'B', 99);

    if ($allowed) {
        $result = MutationLedger::replay([...$history, $next]);
        expect($result['state']->status)->not->toBeNull();

        return;
    }

    expect(fn () => MutationLedger::replay([...$history, $next]))->toThrow(LedgerViolation::class);
})->with(function () {
    $table = [
        // from state        => allowed next types
        'none' => ['initial', 'birth', 'move_in'],
        'active' => ['move_within', 'move_out', 'death'],
        'moved_out' => ['move_in'],
        'deceased' => [],
    ];

    foreach ($table as $from => $allowedTypes) {
        foreach (MutationType::values() as $type) {
            yield "{$from} + {$type}" => [$from === 'none' ? null : $from, $type, in_array($type, $allowedTypes, true)];
        }
    }
});

it('mirrors the allowed list in allowedFrom()', function () {
    expect(MutationLedger::allowedFrom(null))->toBe([MutationType::Initial, MutationType::Birth, MutationType::MoveIn])
        ->and(MutationLedger::allowedFrom(ResidentStatus::Deceased))->toBe([]);
});

it('tracks the unit through a life and clears it when the resident leaves', function () {
    $result = MutationLedger::replay([
        ledMutation('initial', '2027-01-01', 'A', 1),
        ledMutation('move_within', '2027-02-01', 'B', 2),
        ledMutation('move_out', '2027-03-01', null, 3),
        ledMutation('move_in', '2027-04-01', 'C', 4),
        ledMutation('death', '2027-05-01', null, 5),
    ]);

    expect($result['state']->status)->toBe(ResidentStatus::Deceased)
        ->and($result['state']->householdUnitId)->toBeNull();

    $afterReturn = MutationLedger::replay(array_slice(ledHistory('moved_out'), 0, 2) + [2 => ledMutation('move_in', '2027-04-01', 'C', 3)]);
    expect($afterReturn['state'])->toEqual(new ResidentState(ResidentStatus::Active, 'C'));
});

it('reports the state just before each mutation, which is where from_household_unit comes from', function () {
    $initial = ledMutation('initial', '2027-01-01', 'A', 1);
    $within = ledMutation('move_within', '2027-02-01', 'B', 2);
    $out = ledMutation('move_out', '2027-03-01', null, 3);

    $result = MutationLedger::replay([$out, $initial, $within]); // order given does not matter

    expect($result['before'][spl_object_id($initial)]->status)->toBeNull()
        ->and($result['before'][spl_object_id($within)]->householdUnitId)->toBe('A')
        ->and($result['before'][spl_object_id($out)]->householdUnitId)->toBe('B');
});

it('orders by date, then by arrival, and puts an unsaved mutation last on its day', function () {
    $out = ledMutation('move_out', '2027-02-01', null, 5);
    $inAgain = ledMutation('move_in', '2027-02-01', 'B', 6);
    $initial = ledMutation('initial', '2027-01-01', 'A', 1);
    $unsaved = ledMutation('move_within', '2027-02-01', 'C', 0);

    $order = array_map(fn (Mutation $m) => $m->type->value, MutationLedger::sorted([$unsaved, $inAgain, $out, $initial]));

    expect($order)->toBe(['initial', 'move_out', 'move_in', 'move_within']);
    // Same day: out then in is a valid return; replaying in that order must succeed.
    expect(MutationLedger::replay([$initial, $out, $inAgain])['state']->householdUnitId)->toBe('B');
});

it('refuses a same-day pair in the impossible arrival order', function () {
    $initial = ledMutation('initial', '2027-01-01', 'A', 1);
    $inFirst = ledMutation('move_in', '2027-02-01', 'B', 2); // arrived first: resident is still active
    $outSecond = ledMutation('move_out', '2027-02-01', null, 3);

    expect(fn () => MutationLedger::replay([$initial, $inFirst, $outSecond]))->toThrow(LedgerViolation::class);
});

it('explains the violation in Indonesian, with the date and the state', function () {
    try {
        MutationLedger::replay([...ledHistory('deceased'), ledMutation('move_out', '2027-03-01', null, 9)]);
    } catch (LedgerViolation $e) {
        expect($e->getMessage())->toBe('Pindah keluar tidak dapat dicatat pada 2027-03-01: status warga saat itu sudah meninggal.')
            ->and($e->mutation->type)->toBe(MutationType::MoveOut);

        return;
    }

    throw new RuntimeException('Expected a violation.');
});

it('gives an empty history no status', function () {
    expect(MutationLedger::replay([])['state']->status)->toBeNull();
});
