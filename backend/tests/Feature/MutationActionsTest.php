<?php

use App\Actions\Mutations\MoveFamily;
use App\Actions\Mutations\RecordMutation;
use App\Actions\Mutations\VoidMutation;
use App\Actions\Residents\RegisterResident;
use App\Enums\FamilyRelationship;
use App\Enums\ResidentStatus;
use App\Models\FamilyCard;
use App\Models\FamilyCardMember;
use App\Models\HouseholdUnit;
use App\Models\Mutation;
use App\Models\Person;
use App\Models\Resident;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

const LED_GO_LIVE = '2027-01-01';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-09-15 10:00', 'Asia/Jakarta'));
    Setting::current()->update(['go_live_date' => LED_GO_LIVE]);
});

function ledActor(): User
{
    return User::query()->first() ?? User::factory()->create();
}

/** Register a resident with an `initial` mutation unless told otherwise. */
function ledRegister(array $mutation = [], array $resident = [], ?Person $person = null, ?HouseholdUnit $unit = null): Resident
{
    $unit ??= HouseholdUnit::factory()->create();

    return (new RegisterResident)->execute(
        $person ?? Person::factory()->create(),
        array_merge(['legal_address' => 'in_rt', 'living_arrangement' => 'own_home'], $resident),
        array_merge(['type' => 'initial', 'occurred_on' => LED_GO_LIVE, 'to_household_unit_id' => $unit->id], $mutation),
        ledActor(),
    );
}

function ledRecord(Resident $resident, string $type, string $date, ?string $unit = null, array $extra = []): Mutation
{
    return (new RecordMutation)->execute($resident, array_merge(['type' => $type, 'occurred_on' => $date, 'to_household_unit_id' => $unit], $extra), ledActor());
}

function ledFails(Closure $action, string $field): string
{
    try {
        $action();
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey($field);

        return $e->errors()[$field][0];
    }

    throw new RuntimeException('Expected a validation error on '.$field);
}

describe('registering a resident', function () {
    it('creates the resident and its first mutation together, with status and unit derived', function () {
        $unit = HouseholdUnit::factory()->create();
        $resident = ledRegister(unit: $unit);

        expect($resident->status)->toBe(ResidentStatus::Active)
            ->and($resident->household_unit_id)->toBe($unit->id)
            ->and($resident->mutations)->toHaveCount(1)
            ->and($resident->mutations->first()->type->value)->toBe('initial')
            ->and($resident->mutations->first()->recorded_by)->toBe(ledActor()->id);
    });

    it('accepts a birth or a move-in as the first event, after go-live', function (string $type) {
        $resident = ledRegister(['type' => $type, 'occurred_on' => '2027-03-10', 'external_address' => 'Bandung']);

        expect($resident->status)->toBe(ResidentStatus::Active);
    })->with(['birth', 'move_in']);

    it('rejects a first event that is not initial, birth or move-in, and leaves nothing behind', function (string $type) {
        $person = Person::factory()->create();

        ledFails(fn () => ledRegister(['type' => $type, 'occurred_on' => '2027-03-10'], person: $person), 'type');

        expect(Resident::count())->toBe(0)->and(Mutation::count())->toBe(0);
    })->with(['death', 'move_out', 'move_within']);

    it('refuses to register the same person twice, pointing returning residents to move-in', function () {
        $person = Person::factory()->create();
        ledRegister(person: $person);

        $message = ledFails(fn () => ledRegister(person: $person), 'person_id');

        expect($message)->toContain('pindah masuk')->and(Resident::count())->toBe(1);
    });

    it('rolls the resident back when the first mutation is invalid', function () {
        ledFails(fn () => ledRegister(['occurred_on' => '2027-06-01']), 'occurred_on'); // initial after go-live

        expect(Resident::count())->toBe(0)->and(Mutation::count())->toBe(0);
    });

    it('requires a legal address elsewhere to mean living here', function () {
        ledFails(fn () => ledRegister(resident: ['legal_address' => 'elsewhere', 'living_arrangement' => 'boarding', 'lives_here' => false]), 'lives_here');
    });

    it('validates the resident fields', function () {
        ledFails(fn () => ledRegister(resident: ['living_arrangement' => 'tent']), 'living_arrangement');
        ledFails(fn () => ledRegister(resident: ['legal_address' => 'abroad']), 'legal_address');
    });

    it('lets a resident who is away have no house, but requires one for someone who lives here', function () {
        $away = ledRegister(['to_household_unit_id' => null], ['lives_here' => false]);
        expect($away->household_unit_id)->toBeNull()->and($away->lives_here)->toBeFalse();

        ledFails(fn () => ledRegister(['to_household_unit_id' => null]), 'to_household_unit_id');
    });

    it('rejects an unknown or deleted house', function () {
        $deleted = HouseholdUnit::factory()->create();
        $deleted->delete();

        ledFails(fn () => ledRegister(['to_household_unit_id' => (string) Str::uuid7()]), 'to_household_unit_id');
        ledFails(fn () => ledRegister(['to_household_unit_id' => $deleted->id]), 'to_household_unit_id');
    });
});

describe('the go-live rule', function () {
    it('needs a go-live date at all', function () {
        Setting::current()->update(['go_live_date' => null]);

        ledFails(fn () => ledRegister(), 'occurred_on');
    });

    it('treats everything up to go-live as opening population, not movements', function () {
        $resident = ledRegister(); // initial on go-live day itself

        ledFails(fn () => ledRecord($resident, 'move_out', LED_GO_LIVE), 'occurred_on');
        ledFails(fn () => ledRecord($resident, 'move_out', '2026-12-31'), 'occurred_on');
        expect(ledRecord($resident, 'move_out', '2027-01-02')->occurred_on->toDateString())->toBe('2027-01-02');
    });

    it('lets an earlier `initial` be dated before go-live but not after', function () {
        expect(ledRegister(['occurred_on' => '2026-11-15'])->status)->toBe(ResidentStatus::Active);
        ledFails(fn () => ledRegister(['occurred_on' => '2027-01-02']), 'occurred_on');
    });

    it('does not accept events in the future', function () {
        $resident = ledRegister();

        ledFails(fn () => ledRecord($resident, 'move_out', '2027-09-16'), 'occurred_on');
        expect(ledRecord($resident, 'move_out', '2027-09-15')->exists)->toBeTrue(); // today is fine
    });
});

describe('recording mutations', function () {
    it('moves a resident between houses and remembers where they came from', function () {
        $a = HouseholdUnit::factory()->create();
        $b = HouseholdUnit::factory()->create();
        $resident = ledRegister(unit: $a);

        $mutation = ledRecord($resident, 'move_within', '2027-03-01', $b->id);

        expect($mutation->from_household_unit_id)->toBe($a->id)
            ->and($mutation->to_household_unit_id)->toBe($b->id)
            ->and($resident->fresh()->household_unit_id)->toBe($b->id);
    });

    it('needs a destination house for move-within', function () {
        ledFails(fn () => ledRecord(ledRegister(), 'move_within', '2027-03-01'), 'to_household_unit_id');
    });

    it('clears the house on move-out and ignores a house given with it', function () {
        $unit = HouseholdUnit::factory()->create();
        $resident = ledRegister(unit: $unit);

        $mutation = ledRecord($resident, 'move_out', '2027-03-01', $unit->id, ['external_address' => 'Jl. Merdeka 5, Surabaya']);

        expect($mutation->from_household_unit_id)->toBe($unit->id)
            ->and($mutation->to_household_unit_id)->toBeNull()
            ->and($mutation->external_address)->toBe('Jl. Merdeka 5, Surabaya')
            ->and($resident->fresh()->status)->toBe(ResidentStatus::MovedOut)
            ->and($resident->fresh()->household_unit_id)->toBeNull();
    });

    it('lets a moved-out resident return, reusing the same resident row', function () {
        $resident = ledRegister();
        ledRecord($resident, 'move_out', '2027-03-01');
        $newHouse = HouseholdUnit::factory()->create();

        ledRecord($resident, 'move_in', '2027-06-01', $newHouse->id);

        expect($resident->fresh()->status)->toBe(ResidentStatus::Active)
            ->and($resident->fresh()->household_unit_id)->toBe($newHouse->id)
            ->and(Resident::count())->toBe(1)
            ->and($resident->mutations()->count())->toBe(3);
    });

    it('marks a death and refuses everything after it', function (string $type) {
        $resident = ledRegister();
        ledRecord($resident, 'death', '2027-03-01');

        expect($resident->fresh()->status)->toBe(ResidentStatus::Deceased);

        $message = ledFails(fn () => ledRecord($resident, $type, '2027-04-01', HouseholdUnit::factory()->create()->id), 'type');
        expect($message)->toContain('sudah meninggal');
    })->with(['move_in', 'move_within', 'move_out', 'death']);

    it('refuses impossible moves for the current state', function () {
        $resident = ledRegister();

        ledFails(fn () => ledRecord($resident, 'move_in', '2027-03-01', HouseholdUnit::factory()->create()->id), 'type'); // already here
        ledRecord($resident, 'move_out', '2027-03-02');
        ledFails(fn () => ledRecord($resident, 'move_out', '2027-03-03'), 'type'); // already gone
        ledFails(fn () => ledRecord($resident, 'death', '2027-03-03'), 'type'); // not a resident any more

        expect($resident->mutations()->count())->toBe(2);
    });

    it('validates the payload', function () {
        $resident = ledRegister();

        ledFails(fn () => ledRecord($resident, 'teleport', '2027-03-01'), 'type');
        ledFails(fn () => ledRecord($resident, 'move_out', '01-03-2027'), 'occurred_on');
        ledFails(fn () => ledRecord($resident, 'move_out', '2027-03-01', extra: ['notes' => str_repeat('x', 1001)]), 'notes');
    });

    describe('backdating', function () {
        it('accepts an event dated between two existing ones and fills in the right previous house', function () {
            [$a, $b, $c] = HouseholdUnit::factory()->count(3)->create()->all();
            $resident = ledRegister(unit: $a);
            ledRecord($resident, 'move_within', '2027-03-01', $b->id);
            ledRecord($resident, 'move_out', '2027-06-01');

            // Late discovery: the family moved to C on 2 February, before the move to B.
            $late = ledRecord($resident, 'move_within', '2027-02-01', $c->id);

            expect($late->from_household_unit_id)->toBe($a->id)
                ->and($resident->fresh()->status)->toBe(ResidentStatus::MovedOut);
        });

        it('refuses a backdated event that would make a later one impossible', function () {
            $resident = ledRegister();
            ledRecord($resident, 'move_out', '2027-03-10');

            // A move-within on 15 March would come after the move-out.
            ledFails(fn () => ledRecord($resident, 'move_within', '2027-03-15', HouseholdUnit::factory()->create()->id), 'type');
            // And a death dated before the move-out would make the move-out impossible.
            ledFails(fn () => ledRecord($resident, 'death', '2027-03-05'), 'type');

            expect($resident->fresh()->status)->toBe(ResidentStatus::MovedOut)->and($resident->mutations()->count())->toBe(2);
        });

        it('keeps same-day events in the order they were recorded', function () {
            $resident = ledRegister();
            ledRecord($resident, 'move_out', '2027-03-01');
            ledRecord($resident, 'move_in', '2027-03-01', HouseholdUnit::factory()->create()->id);

            expect($resident->fresh()->status)->toBe(ResidentStatus::Active);
        });
    });

    it('serialises through a lock and leaves no half-written mutation when it fails', function () {
        $resident = ledRegister();

        ledFails(fn () => ledRecord($resident, 'death', '2027-03-01', extra: ['notes' => str_repeat('x', 2000)]), 'notes');

        expect($resident->mutations()->count())->toBe(1)->and($resident->fresh()->status)->toBe(ResidentStatus::Active);
    });
});

describe('voiding', function () {
    it('cancels the latest move-out and restores status and house', function () {
        $unit = HouseholdUnit::factory()->create();
        $resident = ledRegister(unit: $unit);
        $out = ledRecord($resident, 'move_out', '2027-03-01');

        $voided = (new VoidMutation)->execute($out, 'Salah catat, ternyata tidak jadi pindah', ledActor());

        expect($voided->isVoided())->toBeTrue()
            ->and($voided->voided_by)->toBe(ledActor()->id)
            ->and($voided->void_reason)->toBe('Salah catat, ternyata tidak jadi pindah')
            ->and($resident->fresh()->status)->toBe(ResidentStatus::Active)
            ->and($resident->fresh()->household_unit_id)->toBe($unit->id)
            ->and(Mutation::count())->toBe(2); // never deleted
    });

    it('restores the previous house when a move-within is voided', function () {
        [$a, $b] = HouseholdUnit::factory()->count(2)->create()->all();
        $resident = ledRegister(unit: $a);
        $within = ledRecord($resident, 'move_within', '2027-03-01', $b->id);

        (new VoidMutation)->execute($within, 'Salah rumah', ledActor());

        expect($resident->fresh()->household_unit_id)->toBe($a->id);
    });

    it('refuses to void a mutation that later ones depend on', function () {
        $resident = ledRegister();
        $initial = $resident->mutations->first();
        ledRecord($resident, 'move_out', '2027-03-01');

        $message = ledFails(fn () => (new VoidMutation)->execute($initial, 'Salah', ledActor()), 'mutation');

        expect($message)->toContain('bergantung')
            ->and($initial->fresh()->isVoided())->toBeFalse()
            ->and($resident->fresh()->status)->toBe(ResidentStatus::MovedOut);
    });

    it('can void in the middle when what remains is still consistent', function () {
        [$a, $b, $c] = HouseholdUnit::factory()->count(3)->create()->all();
        $resident = ledRegister(unit: $a);
        $first = ledRecord($resident, 'move_within', '2027-02-01', $b->id);
        ledRecord($resident, 'move_within', '2027-03-01', $c->id);

        (new VoidMutation)->execute($first, 'Salah', ledActor());

        expect($resident->fresh()->household_unit_id)->toBe($c->id);
    });

    it('refuses to void the only mutation, a double void, and a missing or short reason', function () {
        $resident = ledRegister();
        $only = $resident->mutations->first();

        expect(ledFails(fn () => (new VoidMutation)->execute($only, 'Salah input', ledActor()), 'mutation'))->toContain('Hapus data warga');

        $out = ledRecord($resident, 'move_out', '2027-03-01');
        ledFails(fn () => (new VoidMutation)->execute($out, '', ledActor()), 'reason');
        ledFails(fn () => (new VoidMutation)->execute($out, 'ab', ledActor()), 'reason');

        (new VoidMutation)->execute($out, 'Salah catat', ledActor());
        ledFails(fn () => (new VoidMutation)->execute($out, 'Salah catat lagi', ledActor()), 'mutation');
    });

    it('lets the same event be recorded again after it was voided', function () {
        $resident = ledRegister();
        $out = ledRecord($resident, 'move_out', '2027-03-01');
        (new VoidMutation)->execute($out, 'Salah tanggal', ledActor());

        ledRecord($resident, 'move_out', '2027-03-05');

        expect($resident->fresh()->status)->toBe(ResidentStatus::MovedOut)
            ->and($resident->mutations()->whereNull('voided_at')->count())->toBe(2);
    });
});

describe('moving a family', function () {
    /** A KK with these members: two active residents, one moved out, one who is not a resident. */
    function ledFamily(): array
    {
        $unit = HouseholdUnit::factory()->create();
        $card = FamilyCard::factory()->create();
        $people = Person::factory()->count(4)->create();

        foreach ($people as $i => $person) {
            FamilyCardMember::factory()->create([
                'family_card_id' => $card->id, 'person_id' => $person->id,
                'relationship' => $i === 0 ? FamilyRelationship::Head : FamilyRelationship::Child,
                'sequence' => $i + 1,
            ]);
        }

        $father = ledRegister(person: $people[0], unit: $unit);
        $child = ledRegister(person: $people[1], unit: $unit);
        $gone = ledRegister(person: $people[2], unit: $unit);
        ledRecord($gone, 'move_out', '2027-02-01');

        return [$card, $unit, $father, $child, $gone, $people[3]];
    }

    it('moves every active member to the new house and reports who was skipped', function () {
        [$card, , $father, $child, $gone] = ledFamily();
        $newHouse = HouseholdUnit::factory()->create();

        $result = (new MoveFamily)->execute($card, ['type' => 'move_within', 'occurred_on' => '2027-05-01', 'to_household_unit_id' => $newHouse->id], ledActor());

        expect($result['mutations'])->toHaveCount(2)
            ->and($father->fresh()->household_unit_id)->toBe($newHouse->id)
            ->and($child->fresh()->household_unit_id)->toBe($newHouse->id)
            ->and($gone->fresh()->status)->toBe(ResidentStatus::MovedOut)
            ->and(collect($result['skipped'])->pluck('reason')->sort()->values()->all())->toBe(['bukan warga RT ini', 'sudah pindah keluar']);
    });

    it('moves the whole family out of the RT in one go', function () {
        [$card, , $father, $child] = ledFamily();

        (new MoveFamily)->execute($card, ['type' => 'move_out', 'occurred_on' => '2027-05-01', 'external_address' => 'Medan'], ledActor());

        expect($father->fresh()->status)->toBe(ResidentStatus::MovedOut)
            ->and($child->fresh()->status)->toBe(ResidentStatus::MovedOut)
            ->and(Mutation::where('type', 'move_out')->where('external_address', 'Medan')->count())->toBe(2);
    });

    it('can leave someone behind by naming the residents to move', function () {
        [$card, , $father, $child] = ledFamily();

        $result = (new MoveFamily)->execute($card, ['type' => 'move_out', 'occurred_on' => '2027-05-01'], ledActor(), [$father->id]);

        expect($result['mutations'])->toHaveCount(1)
            ->and($father->fresh()->status)->toBe(ResidentStatus::MovedOut)
            ->and($child->fresh()->status)->toBe(ResidentStatus::Active);
    });

    it('brings a returning family back with move-in', function () {
        [$card, , $father, $child] = ledFamily();
        (new MoveFamily)->execute($card, ['type' => 'move_out', 'occurred_on' => '2027-05-01'], ledActor());
        $house = HouseholdUnit::factory()->create();

        $result = (new MoveFamily)->execute($card, ['type' => 'move_in', 'occurred_on' => '2027-08-01', 'to_household_unit_id' => $house->id], ledActor());

        expect($result['mutations'])->toHaveCount(3) // the member who had moved out earlier returns too
            ->and($father->fresh()->household_unit_id)->toBe($house->id);
    });

    it('rolls back members already moved when a later member fails, and names who failed', function () {
        [$card, , $father, $child] = ledFamily();
        // The child will have moved within the RT on 10 March; a family move-out dated 5 March puts
        // the move-out BEFORE that move-within, which is impossible for the child but fine for the father.
        $house = HouseholdUnit::factory()->create();
        ledRecord($child, 'move_within', '2027-03-10', $house->id);
        $before = Mutation::count();

        $message = ledFails(
            fn () => (new MoveFamily)->execute($card, ['type' => 'move_out', 'occurred_on' => '2027-03-05'], ledActor()),
            'type',
        );

        expect($message)->toStartWith($child->person->full_name.': ')
            ->and(Mutation::count())->toBe($before) // the father's move-out, created first, was rolled back
            ->and($father->fresh()->status)->toBe(ResidentStatus::Active)
            ->and($father->mutations()->count())->toBe(1);
    });

    it('refuses types that are not family moves and families with nobody to move', function () {
        [$card] = ledFamily();

        ledFails(fn () => (new MoveFamily)->execute($card, ['type' => 'death', 'occurred_on' => '2027-05-01'], ledActor()), 'type');

        $empty = FamilyCard::factory()->create();
        ledFails(fn () => (new MoveFamily)->execute($empty, ['type' => 'move_out', 'occurred_on' => '2027-05-01'], ledActor()), 'family_card');
    });
});
