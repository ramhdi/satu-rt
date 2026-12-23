<?php

use App\Actions\Mutations\RecordMutation;
use App\Actions\Mutations\VoidMutation;
use App\Actions\Residents\RegisterResident;
use App\Enums\MutationType;
use App\Enums\ResidentStatus;
use App\Enums\Sex;
use App\Models\HouseholdUnit;
use App\Models\Mutation;
use App\Models\Person;
use App\Models\Resident;
use App\Models\Setting;
use App\Models\User;
use App\Support\Ledger\MutationLedger;
use App\Support\Reports\PopulationMovement;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-09-15 10:00', 'Asia/Jakarta'));
    Setting::current()->update(['go_live_date' => '2027-01-01']);
});

/** Register someone with a given sex and legal address, first event as given. */
function r2Resident(string $sex, string $legal, string $type, string $date, ?HouseholdUnit $unit = null): Resident
{
    $unit ??= HouseholdUnit::factory()->create();

    return (new RegisterResident)->execute(
        Person::factory()->create(['sex' => Sex::from($sex)]),
        ['legal_address' => $legal, 'living_arrangement' => $legal === 'in_rt' ? 'own_home' : 'boarding'],
        ['type' => $type, 'occurred_on' => $date, 'to_household_unit_id' => $unit->id],
        User::query()->first() ?? User::factory()->create(),
    );
}

function r2Record(Resident $resident, string $type, string $date, ?string $unit = null): Mutation
{
    return (new RecordMutation)->execute($resident, ['type' => $type, 'occurred_on' => $date, 'to_household_unit_id' => $unit], User::query()->first());
}

function r2Month(string $month): array
{
    return (new PopulationMovement)->forMonth(Carbon::parse($month.'-15'));
}

/** @return array{male: int, female: int, total: int} */
function r2Cell(array $report, string $group, string $line): array
{
    return $report[$group][$line];
}

describe('a known month', function () {
    beforeEach(function () {
        // Opening population at go-live: 3 men and 1 woman with a legal address here, 1 man who lives here but is registered elsewhere.
        $this->m1 = r2Resident('male', 'in_rt', 'initial', '2027-01-01');
        $this->m2 = r2Resident('male', 'in_rt', 'initial', '2027-01-01');
        $this->m3 = r2Resident('male', 'in_rt', 'initial', '2027-01-01');
        $this->f1 = r2Resident('female', 'in_rt', 'initial', '2027-01-01');
        $this->e1 = r2Resident('male', 'elsewhere', 'initial', '2027-01-01');

        // February: a baby girl is born, a man moves in, a man dies, a woman moves out, one household moves house.
        r2Resident('female', 'in_rt', 'birth', '2027-02-10');
        r2Resident('male', 'elsewhere', 'move_in', '2027-02-12');
        r2Record($this->m1, 'death', '2027-02-15');
        r2Record($this->f1, 'move_out', '2027-02-20');
        r2Record($this->m2, 'move_within', '2027-02-21', HouseholdUnit::factory()->create()->id);
    });

    it('balances February and splits it by sex and legal address', function () {
        $feb = r2Month('2027-02');

        expect(r2Cell($feb, 'all', 'opening'))->toBe(['male' => 4, 'female' => 1, 'total' => 5])
            ->and(r2Cell($feb, 'all', 'births'))->toBe(['male' => 0, 'female' => 1, 'total' => 1])
            ->and(r2Cell($feb, 'all', 'moved_in'))->toBe(['male' => 1, 'female' => 0, 'total' => 1])
            ->and(r2Cell($feb, 'all', 'deaths'))->toBe(['male' => 1, 'female' => 0, 'total' => 1])
            ->and(r2Cell($feb, 'all', 'moved_out'))->toBe(['male' => 0, 'female' => 1, 'total' => 1])
            ->and(r2Cell($feb, 'all', 'ending'))->toBe(['male' => 4, 'female' => 1, 'total' => 5])
            // Legal and non-legal residents are reported in separate columns.
            ->and(r2Cell($feb, 'in_rt', 'opening')['total'])->toBe(4)
            ->and(r2Cell($feb, 'elsewhere', 'opening')['total'])->toBe(1)
            ->and(r2Cell($feb, 'in_rt', 'births')['total'])->toBe(1)
            ->and(r2Cell($feb, 'elsewhere', 'moved_in')['total'])->toBe(1)
            ->and(r2Cell($feb, 'in_rt', 'ending')['total'] + r2Cell($feb, 'elsewhere', 'ending')['total'])->toBe(5);
    });

    it('does not count a move within the RT as a movement', function () {
        $feb = r2Month('2027-02');

        expect($feb['all']['moved_in']['total'] + $feb['all']['moved_out']['total'])->toBe(2);
    });

    it('carries the ending of one month into the opening of the next', function () {
        $feb = r2Month('2027-02');
        $mar = r2Month('2027-03');

        expect($mar['all']['opening'])->toBe($feb['all']['ending'])
            ->and($mar['all']['births']['total'] + $mar['all']['deaths']['total'])->toBe(0)
            ->and($mar['all']['ending'])->toBe($feb['all']['ending']);
    });

    it('counts the opening population in the go-live month, never as moved in', function () {
        $jan = r2Month('2027-01');

        expect(r2Cell($jan, 'all', 'opening')['total'])->toBe(5)
            ->and(r2Cell($jan, 'all', 'moved_in')['total'])->toBe(0)
            ->and(r2Cell($jan, 'all', 'ending')['total'])->toBe(5);
    });

    it('shows an empty report for months before go-live', function () {
        $dec = r2Month('2026-12');

        foreach (PopulationMovement::LINES as $line) {
            expect($dec['all'][$line]['total'])->toBe(0);
        }
    });

    it('ignores voided mutations, and a voided death brings the person back', function () {
        $death = Mutation::query()->where('type', MutationType::Death->value)->firstOrFail();

        (new VoidMutation)->execute($death, 'Salah catat', User::query()->first());

        $feb = r2Month('2027-02');
        expect(r2Cell($feb, 'all', 'deaths')['total'])->toBe(0)
            ->and(r2Cell($feb, 'all', 'ending')['total'])->toBe(6)
            ->and($this->m1->fresh()->status)->toBe(ResidentStatus::Active);
    });

    it('ignores deleted residents', function () {
        $this->e1->delete();

        expect(r2Cell(r2Month('2027-02'), 'all', 'opening')['total'])->toBe(4);
    });

    it('matches the current register: ending of this month equals the active residents', function () {
        $sep = r2Month('2027-09');

        expect(r2Cell($sep, 'all', 'ending')['total'])->toBe(Resident::where('status', 'active')->count());
    });

    it('lets a person who leaves and returns count in both lines of the same month', function () {
        $house = HouseholdUnit::factory()->create();
        r2Record($this->m3, 'move_out', '2027-04-05');
        r2Record($this->m3, 'move_in', '2027-04-25', $house->id);

        $apr = r2Month('2027-04');

        expect(r2Cell($apr, 'all', 'moved_out')['total'])->toBe(1)
            ->and(r2Cell($apr, 'all', 'moved_in')['total'])->toBe(1)
            ->and(r2Cell($apr, 'all', 'ending')['total'])->toBe(r2Cell($apr, 'all', 'opening')['total']);
    });
});

/**
 * The strongest check on the ledger: build a random but valid history through the real Actions
 * (including rejected attempts, backdating and voids), then compare three independent views.
 *
 *  1. stored `residents.status` / `household_unit_id`  vs  a fresh replay of the mutations
 *  2. the report's ending population for every month  vs  counting who is active at that month's end
 *  3. the identity opening + births + in - deaths - out = ending, and ending(M) = opening(M+1)
 */
describe('invariants over random histories', function () {
    it('holds for every month, sex and legal address', function (int $seed) {
        mt_srand($seed);
        $actor = User::factory()->create();
        $units = HouseholdUnit::factory()->count(6)->create();
        $date = fn (int $monthFrom, int $monthTo) => sprintf('2027-%02d-%02d', random_int($monthFrom, $monthTo), random_int(1, 28));
        $applied = $rejected = 0;

        // 40 residents: some in the opening population, some arriving later by birth or move-in.
        $residents = [];
        foreach (range(1, 40) as $i) {
            $arrival = $i <= 20 ? ['initial', '2027-01-01'] : [mt_rand(0, 1) ? 'birth' : 'move_in', $date(1, 8)];
            if ($arrival[1] === '2027-01-01' && $arrival[0] !== 'initial') {
                $arrival[1] = '2027-01-02';
            }

            $legal = mt_rand(0, 4) === 0 ? 'elsewhere' : 'in_rt';
            $residents[] = (new RegisterResident)->execute(
                Person::factory()->create(['sex' => mt_rand(0, 1) ? Sex::Male : Sex::Female]),
                ['legal_address' => $legal, 'living_arrangement' => $legal === 'in_rt' ? 'own_home' : 'boarding'],
                ['type' => $arrival[0], 'occurred_on' => $arrival[1], 'to_household_unit_id' => $units->random()->id],
                $actor,
            );
        }

        // 200 random operations: mostly valid next steps, some deliberately impossible, some backdated, some voids.
        foreach (range(1, 200) as $step) {
            $resident = $residents[array_rand($residents)];

            try {
                if (mt_rand(1, 10) === 1) {
                    $candidates = $resident->mutations()->whereNull('voided_at')->get();
                    (new VoidMutation)->execute($candidates->random(), 'Koreksi acak', $actor);
                } else {
                    $allowed = MutationLedger::allowedFrom($resident->fresh()->status);
                    $type = mt_rand(1, 6) === 1 || $allowed === [] ? MutationType::cases()[array_rand(MutationType::cases())] : $allowed[array_rand($allowed)];
                    $latest = $resident->mutations()->whereNull('voided_at')->max('occurred_on');
                    $when = mt_rand(1, 5) === 1 ? $date(1, 8) : $date((int) substr((string) $latest, 5, 2), 9);
                    (new RecordMutation)->execute($resident, [
                        'type' => $type->value, 'occurred_on' => min($when, '2027-09-15'), 'to_household_unit_id' => $units->random()->id,
                    ], $actor);
                }
                $applied++;
            } catch (ValidationException) {
                $rejected++;
            }
        }

        // The run must be meaningful: plenty of accepted and plenty of refused attempts.
        expect($applied)->toBeGreaterThan(60)->and($rejected)->toBeGreaterThan(10);

        // 1. Stored projection == replay of the non-voided mutations.
        foreach (Resident::query()->with('mutations')->get() as $resident) {
            $state = MutationLedger::replay($resident->mutations->whereNull('voided_at')->all())['state'];

            expect($resident->status)->toBe($state->status)
                ->and($resident->household_unit_id)->toBe($state->householdUnitId);
        }

        // 2 + 3. Every month from go-live to today.
        $mutations = Mutation::query()->whereNull('voided_at')->get()->groupBy('resident_id');
        $people = Resident::query()->with('person')->get()->keyBy('id');
        $previousEnding = null;

        foreach (range(1, 9) as $monthNumber) {
            $month = sprintf('2027-%02d', $monthNumber);
            $end = Carbon::parse($month.'-01')->endOfMonth()->toDateString();
            $report = r2Month($month);

            // Oracle: who is active at the end of the month, by replaying only what had happened by then.
            $expected = ['all' => ['male' => 0, 'female' => 0], 'in_rt' => ['male' => 0, 'female' => 0], 'elsewhere' => ['male' => 0, 'female' => 0]];
            foreach ($mutations as $residentId => $list) {
                $upToMonthEnd = $list->filter(fn (Mutation $m) => $m->occurred_on->toDateString() <= $end)->all();
                if ($upToMonthEnd === [] || MutationLedger::replay($upToMonthEnd)['state']->status !== ResidentStatus::Active) {
                    continue;
                }
                $resident = $people[$residentId];
                $sex = $resident->person->sex->value;
                $expected['all'][$sex]++;
                $expected[$resident->legal_address->value][$sex]++;
            }

            foreach (['all', 'in_rt', 'elsewhere'] as $group) {
                $cells = $report[$group];

                expect($cells['ending']['male'])->toBe($expected[$group]['male'], "{$month} {$group} male ending")
                    ->and($cells['ending']['female'])->toBe($expected[$group]['female'], "{$month} {$group} female ending");

                foreach (['male', 'female', 'total'] as $column) {
                    expect($cells['opening'][$column] + $cells['births'][$column] + $cells['moved_in'][$column] - $cells['deaths'][$column] - $cells['moved_out'][$column])
                        ->toBe($cells['ending'][$column], "{$month} {$group} {$column} identity");
                }
            }

            if ($previousEnding !== null) {
                expect($report['all']['opening'])->toBe($previousEnding, "{$month} opening = previous ending");
            }
            $previousEnding = $report['all']['ending'];
        }

        // The last month ends in the present: it must equal the register as stored.
        expect($previousEnding['total'])->toBe(Resident::where('status', 'active')->count());
    })->with([1, 20270101, 424242]);
});
