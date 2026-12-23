<?php

use App\Actions\Documents\ApplyDocument;
use App\Actions\Documents\ReviewDocument;
use App\Enums\LeaveReason;
use App\Enums\ResidentStatus;
use App\Exceptions\DuplicateRecordException;
use App\Models\FamilyCard;
use App\Models\FamilyCardMember;
use App\Models\HouseholdUnit;
use App\Models\Mutation;
use App\Models\Person;
use App\Models\PersonDocument;
use App\Models\Resident;
use App\Models\Setting;
use App\Models\User;
use App\Support\Documents\ApplyResult;
use App\Support\Documents\DocumentChecklist;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

// Synthetic NIKs (province 99): <99><kk><kec><DDMMYY><serial>; day +40 for women.
const DOC_BUDI = '9901011705900001';   // male, 17-05-1990
const DOC_SITI = '9901015705900002';   // female, 17-05-1990
const DOC_ANDI = '9901010101150003';   // male, 01-01-2015

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-09-15 10:00', 'Asia/Jakarta'));
    Setting::current()->update(['go_live_date' => '2027-01-01', 'rt_number' => '003', 'rw_number' => '005', 'village' => 'Sukamaju']);
    $this->actor = User::factory()->create();
});

function docBudi(array $o = []): array
{
    return ['nik' => DOC_BUDI, 'full_name' => 'BUDI SANTOSO', 'sex' => 'male', 'birth_date' => '1990-05-17', 'birth_place' => 'BANDUNG', 'occupation' => 'GURU', 'mother_name' => 'ANI', ...$o];
}

function docSiti(array $o = []): array
{
    return ['nik' => DOC_SITI, 'full_name' => 'SITI AMINAH', 'sex' => 'female', 'birth_date' => '1990-05-17', 'birth_place' => 'BANDUNG', ...$o];
}

function docAndi(array $o = []): array
{
    return ['nik' => DOC_ANDI, 'full_name' => 'ANDI SANTOSO', 'sex' => 'male', 'birth_date' => '2015-01-01', 'birth_place' => 'BANDUNG', ...$o];
}

function docKtp(array $fields, ?string $issuedOn = '2026-01-10', array $subject = []): array
{
    return ['document_type' => 'ktp', 'issued_on' => $issuedOn, 'person' => ['fields' => $fields, ...$subject]];
}

function docKk(array $members, ?string $issuedOn = '2026-02-01', array $extra = [], array $card = []): array
{
    return [
        'document_type' => 'kk', 'issued_on' => $issuedOn,
        'card' => ['fields' => ['family_card_number' => '9901010101010001', 'head_name' => 'BUDI SANTOSO', 'address' => 'GG. MAWAR 3', 'rt' => '003', 'rw' => '005', 'village' => 'Sukamaju', ...($card['fields'] ?? [])], ...array_diff_key($card, ['fields' => 1])],
        'members' => $members,
        ...$extra,
    ];
}

function docApply(array $input): ApplyResult
{
    return (new ApplyDocument)->execute($input, test()->actor);
}

/** @return array<string, list<string>> */
function docErrors(array $input): array
{
    try {
        docApply($input);
    } catch (ValidationException $e) {
        return $e->errors();
    }

    throw new RuntimeException('Expected a validation error.');
}

function docUnit(): string
{
    return HouseholdUnit::factory()->create()->id;
}

describe('a KTP', function () {
    it('creates a new person, stamps each field with the document and records it', function () {
        $result = docApply(docKtp(docBudi()));

        $person = $result->persons[0];
        expect($person->nik)->toBe(DOC_BUDI)
            ->and($person->field_sources['occupation'])->toBe(['doc' => 'ktp', 'issued_on' => '2026-01-10'])
            ->and($person->field_sources)->not->toHaveKey('religion')
            ->and($person->field_sources)->not->toHaveKey('nationality')
            ->and($result->documents)->toHaveCount(1)
            ->and($result->documents[0]->document_type->value)->toBe('ktp')
            ->and($result->documents[0]->issued_on->toDateString())->toBe('2026-01-10')
            ->and($result->documents[0]->received_on->toDateString())->toBe('2027-09-15')
            ->and($result->documents[0]->family_card_id)->toBeNull()
            ->and($result->card)->toBeNull()
            ->and(Resident::count())->toBe(0);
    });

    it('registers the person as a resident in the same step when the review form asks for it', function () {
        $unit = docUnit();

        $result = docApply(docKtp(docBudi(), subject: ['resident' => [
            'legal_address' => 'in_rt', 'living_arrangement' => 'own_home',
            'mutation' => ['type' => 'move_in', 'occurred_on' => '2027-09-01', 'to_household_unit_id' => $unit],
        ]]));

        $resident = $result->residents[0];
        expect($resident->status)->toBe(ResidentStatus::Active)->and($resident->household_unit_id)->toBe($unit)
            ->and(Mutation::count())->toBe(1);
    });

    it('rolls everything back when the resident part is invalid', function () {
        docErrors(docKtp(docBudi(), subject: ['resident' => ['legal_address' => 'in_rt', 'living_arrangement' => 'own_home', 'mutation' => ['type' => 'move_in', 'occurred_on' => '2027-09-01']]]));

        expect(Person::count())->toBe(0)->and(PersonDocument::count())->toBe(0)->and(Resident::count())->toBe(0);
    });

    it('refuses a resident block for someone who already is a resident', function () {
        $person = Person::factory()->create(['nik' => DOC_BUDI]);
        Resident::factory()->create(['person_id' => $person->id]);

        $errors = docErrors(docKtp(docBudi(), subject: ['resident' => ['legal_address' => 'in_rt', 'living_arrangement' => 'own_home', 'mutation' => ['type' => 'move_in', 'occurred_on' => '2027-09-01']]]));

        expect($errors)->toHaveKey('person.resident');
    });

    it('matches by NIK, fills gaps and takes a newer print by default', function () {
        $person = Person::factory()->create(['nik' => DOC_BUDI, 'full_name' => 'BUDI SANTOSO', 'birth_date' => '1990-05-17', 'sex' => 'male', 'occupation' => 'GURU', 'education' => null,
            'field_sources' => ['occupation' => ['doc' => 'ktp', 'issued_on' => '2020-01-01']]]);

        $result = docApply(docKtp(docBudi(['occupation' => 'PETANI', 'education' => 'senior_high']), '2026-01-10'));

        $fresh = $person->fresh();
        expect($result->persons[0]->is($person))->toBeTrue()
            ->and($fresh->occupation)->toBe('PETANI')->and($fresh->education->value)->toBe('senior_high')
            ->and($fresh->field_sources['occupation'])->toBe(['doc' => 'ktp', 'issued_on' => '2026-01-10'])
            ->and(Person::count())->toBe(1);
    });

    it('keeps the stored value when the document is older', function () {
        $person = Person::factory()->create(['nik' => DOC_BUDI, 'occupation' => 'PETANI', 'full_name' => 'BUDI SANTOSO', 'field_sources' => ['occupation' => ['doc' => 'ktp', 'issued_on' => '2026-01-10']]]);

        docApply(docKtp(docBudi(['occupation' => 'GURU']), '2020-01-01'));

        expect($person->fresh()->occupation)->toBe('PETANI')->and($person->fresh()->field_sources['occupation']['issued_on'])->toBe('2026-01-10');
    });

    it('does not save anything until a field without default is decided, and then follows the choice', function () {
        $person = Person::factory()->create(['nik' => DOC_BUDI, 'full_name' => 'BUDI SANTOSO', 'occupation' => 'GURU', 'field_sources' => ['occupation' => ['doc' => 'ktp', 'issued_on' => '2026-01-10']]]);
        $input = docKtp(docBudi(['occupation' => 'PETANI', 'birth_place' => 'JAKARTA']), '2026-01-10'); // same date: no default

        $errors = docErrors($input);

        expect($errors)->toHaveKey('person.choices.occupation')->and($errors['person.choices.occupation'][0])->toContain('Pekerjaan')
            ->and($person->fresh()->occupation)->toBe('GURU')->and(PersonDocument::count())->toBe(0);

        $input['person']['choices'] = ['occupation' => 'keep'];
        docApply($input);
        expect($person->fresh()->occupation)->toBe('GURU')->and(PersonDocument::count())->toBe(1);

        $input['person']['choices'] = ['occupation' => 'new'];
        docApply($input);
        expect($person->fresh()->occupation)->toBe('PETANI');
    });

    it('lets the user override a default', function () {
        $person = Person::factory()->create(['nik' => DOC_BUDI, 'full_name' => 'BUDI SANTOSO', 'occupation' => 'GURU', 'field_sources' => ['occupation' => ['doc' => 'ktp', 'issued_on' => '2020-01-01']]]);

        docApply(docKtp(docBudi(['occupation' => 'PETANI']), '2026-01-10', ['choices' => ['occupation' => 'keep']]));

        expect($person->fresh()->occupation)->toBe('GURU');
    });

    it('does not overwrite a hand-typed correction without asking', function () {
        $person = Person::factory()->create(['nik' => DOC_BUDI, 'full_name' => 'BUDI SANTOSO', 'occupation' => 'GURU', 'field_sources' => ['occupation' => ['doc' => 'manual', 'issued_on' => null]]]);

        expect(docErrors(docKtp(docBudi(['occupation' => 'PETANI']))))->toHaveKey('person.choices.occupation')
            ->and($person->fresh()->occupation)->toBe('GURU');
    });

    it('moves the date of an unchanged value forward', function () {
        $person = Person::factory()->create(['nik' => DOC_BUDI, 'full_name' => 'BUDI SANTOSO', 'birth_place' => 'BANDUNG', 'occupation' => 'GURU',
            'field_sources' => ['occupation' => ['doc' => 'ktp', 'issued_on' => '2020-01-01'], 'birth_place' => ['doc' => 'ktp', 'issued_on' => '2026-06-01']]]);

        docApply(docKtp(docBudi(), '2026-01-10'));

        $sources = $person->fresh()->field_sources;
        expect($sources['occupation']['issued_on'])->toBe('2026-01-10') // confirmed by a later print
            ->and($sources['birth_place']['issued_on'])->toBe('2026-06-01'); // a later source is never moved back
    });

    it('fills in the NIK of a person who had none (a newborn)', function () {
        $baby = Person::factory()->withoutNik()->create(['full_name' => 'ANDI SANTOSO', 'sex' => 'male', 'birth_date' => '2015-01-01']);

        $result = docApply(docKtp(docAndi(), '2027-08-01'));

        expect($result->persons[0]->is($baby))->toBeTrue()->and($baby->fresh()->nik)->toBe(DOC_ANDI)->and(Person::count())->toBe(1);
    });

    it('treats a name and birth date match with a different NIK as ambiguous, and honours the explicit choice', function () {
        $twin = Person::factory()->create(['nik' => DOC_SITI, 'full_name' => 'BUDI SANTOSO', 'sex' => 'male', 'birth_date' => '1990-05-17', 'field_sources' => ['nik' => ['doc' => 'ktp', 'issued_on' => '2020-01-01']]]);

        expect(docErrors(docKtp(docBudi())))->toHaveKey('person.person_id');

        // "It is a different person": a new one is created.
        $new = docApply(docKtp(docBudi(), subject: ['create_new' => true]));
        expect($new->persons[0]->is($twin))->toBeFalse()->and(Person::count())->toBe(2);

        // "It is that person, the NIK was corrected": the NIK is a normal field difference.
        $new->persons[0]->delete();
        $fixed = docApply(docKtp(docBudi(), '2026-01-10', ['person_id' => $twin->id]));
        expect($fixed->persons[0]->is($twin))->toBeTrue()->and($twin->fresh()->nik)->toBe(DOC_BUDI);
    });

    it('blocks a NIK that belongs to a different person than the one chosen', function () {
        $chosen = Person::factory()->create(['nik' => DOC_SITI, 'full_name' => 'BUDI SANTOSO', 'field_sources' => ['nik' => ['doc' => 'ktp', 'issued_on' => '2020-01-01']]]);
        Person::factory()->create(['nik' => DOC_BUDI]);

        // The NIK on the document finds the other person first, so choosing explicitly is what leads here.
        try {
            docApply(docKtp(docBudi(), '2026-01-10', ['person_id' => $chosen->id]));
        } catch (DuplicateRecordException $e) {
            expect($e->existingType)->toBe('Person');

            return;
        }

        throw new RuntimeException('Expected DuplicateRecordException');
    });

    it('warns about an inconsistent NIK but saves', function () {
        $result = docApply(docKtp(docBudi(['birth_date' => '1990-05-18'])));

        expect(array_map(fn ($w) => $w->code, $result->warnings))->toContain('nik_birthdate_mismatch')->and(Person::count())->toBe(1);
    });

    it('validates field values and unknown fields', function () {
        expect(docErrors(docKtp(docBudi(['sex' => 'other']))))->toHaveKey('person.fields.sex')
            ->and(docErrors(docKtp(docBudi(['nik' => '123']))))->toHaveKey('person.fields.nik')
            ->and(docErrors(docKtp(docBudi(['shoe_size' => '42']))))->toHaveKey('person.fields')
            ->and(docErrors(docKtp(docBudi(), '2027-09-16')))->toHaveKey('issued_on');
    });

    it('needs name and sex for a new person only', function () {
        expect(docErrors(docKtp(['nik' => DOC_BUDI])))->toHaveKeys(['person.fields.full_name', 'person.fields.sex']);

        Person::factory()->create(['nik' => DOC_BUDI]);
        expect(docApply(docKtp(['nik' => DOC_BUDI, 'occupation' => 'GURU']))->persons)->toHaveCount(1);
    });
});

describe('a KK', function () {
    function docFamily(): array
    {
        return [
            ['fields' => docBudi(), 'relationship' => 'head', 'sequence' => 1],
            ['fields' => docSiti(), 'relationship' => 'wife', 'sequence' => 2],
            ['fields' => docAndi(), 'relationship' => 'child', 'sequence' => 3],
        ];
    }

    it('creates the card, the people, their memberships and a KK document each', function () {
        $result = docApply(docKk(docFamily()));

        $card = $result->card;
        expect($card->family_card_number)->toBe('9901010101010001')->and($card->is_partial)->toBeFalse()->and($card->issued_on->toDateString())->toBe('2026-02-01')
            ->and($card->head_person_id)->toBe($result->persons[0]->id)
            ->and($card->currentMembers()->count())->toBe(3)
            ->and(FamilyCardMember::where('person_id', $result->persons[2]->id)->first()->relationship->value)->toBe('child')
            ->and(FamilyCardMember::where('person_id', $result->persons[1]->id)->first()->sequence)->toBe(2)
            ->and($result->documents)->toHaveCount(3)
            ->and(PersonDocument::where('document_type', 'kk')->where('family_card_id', $card->id)->count())->toBe(3)
            ->and($result->persons[1]->field_sources['full_name'])->toBe(['doc' => 'kk', 'issued_on' => '2026-02-01']);
    });

    it('takes a resident off the "KK missing" checklist', function () {
        $andi = Person::factory()->create(['nik' => DOC_ANDI, 'full_name' => 'ANDI SANTOSO', 'birth_date' => '2015-01-01', 'sex' => 'male']);
        $resident = Resident::factory()->create(['person_id' => $andi->id]);
        expect(DocumentChecklist::forResident($resident))->toContain('kk_missing');

        docApply(docKk(docFamily()));

        expect(DocumentChecklist::forResident($resident))->not->toContain('kk_missing');
    });

    it('registers new residents together with the KK', function () {
        $unit = docUnit();
        $members = docFamily();
        foreach ($members as &$m) {
            $m['resident'] = ['legal_address' => 'in_rt', 'living_arrangement' => 'own_home', 'mutation' => ['type' => 'move_in', 'occurred_on' => '2027-09-01', 'to_household_unit_id' => $unit]];
        }

        $result = docApply(docKk($members));

        expect($result->residents)->toHaveCount(3)->and(Mutation::count())->toBe(3)->and(Resident::where('household_unit_id', $unit)->count())->toBe(3);
    });

    it('is all or nothing', function () {
        Person::factory()->create(['nik' => DOC_ANDI, 'full_name' => 'SOMEONE ELSE', 'birth_date' => '2000-02-02']);
        $members = docFamily();
        $members[2]['person_id'] = Person::factory()->create(['nik' => '9901010101150099'])->id; // chosen explicitly, but its NIK differs and is taken by another person
        $members[2]['fields']['full_name'] = 'ANDI SANTOSO';

        try {
            docApply(docKk($members));
        } catch (ValidationException) {
        }

        expect(FamilyCard::count())->toBe(0)->and(PersonDocument::count())->toBe(0)->and(Person::where('nik', DOC_BUDI)->exists())->toBeFalse();
    });

    it('rejects the same person twice and a KK without members or number', function () {
        $members = docFamily();
        $members[1]['fields'] = $members[0]['fields'];

        expect(docErrors(docKk($members)))->toHaveKey('members.1')
            ->and(docErrors(docKk([])))->toHaveKey('members')
            ->and(docErrors(docKk(docFamily(), card: ['fields' => ['family_card_number' => null]])))->toHaveKey('card.fields.family_card_number');
    });

    it('imports only the listed person of a partial KK and never asks about missing members', function () {
        $card = FamilyCard::factory()->create(['family_card_number' => '9901010101010001', 'head_name' => 'BUDI SANTOSO', 'address' => 'GG. MAWAR 3', 'issued_on' => '2025-01-01']);
        $relative = Person::factory()->create();
        FamilyCardMember::factory()->create(['family_card_id' => $card->id, 'person_id' => $relative->id]);

        $result = docApply(docKk([['fields' => docAndi(), 'relationship' => 'child']], '2026-02-01', card: ['is_partial' => true]));

        expect($card->currentMembers()->count())->toBe(2)->and($relative->fresh()->currentMembership)->not->toBeNull()->and(Person::count())->toBe(2);
    });

    it('creates a partial card for a partial KK', function () {
        $result = docApply(docKk([['fields' => docAndi(), 'relationship' => 'child']], card: ['is_partial' => true]));

        expect($result->card->is_partial)->toBeTrue()->and(Person::count())->toBe(1);
    });

    describe('on a card we already have', function () {
        function docExistingFamily(): FamilyCard
        {
            docApply(docKk(docFamily(), '2025-01-01'));

            return FamilyCard::firstOrFail();
        }

        it('updates the header by the same rule and moves its date', function () {
            $card = docExistingFamily();

            docApply(docKk(docFamily(), '2026-02-01', card: ['fields' => ['address' => 'GG. MAWAR 9']]));

            expect($card->fresh()->address)->toBe('GG. MAWAR 9')->and($card->fresh()->issued_on->toDateString())->toBe('2026-02-01');
        });

        it('keeps the header of a newer stored card and does not touch its members', function () {
            $card = docExistingFamily();
            $andi = Person::where('nik', DOC_ANDI)->first();

            // An older KK without Andi: nobody is "missing", nothing is closed, the header stays.
            $result = docApply(docKk(array_slice(docFamily(), 0, 2), '2024-01-01', card: ['fields' => ['address' => 'OLD ADDRESS']]));

            expect($card->fresh()->address)->toBe('GG. MAWAR 3')->and($card->fresh()->issued_on->toDateString())->toBe('2025-01-01')
                ->and($andi->fresh()->currentMembership)->not->toBeNull()
                ->and(array_map(fn ($w) => $w->code, $result->warnings))->toBe([])
                ->and(PersonDocument::where('document_type', 'kk')->count())->toBe(5);
        });

        it('asks about everyone who no longer appears, and refuses to guess', function () {
            docExistingFamily();
            $newer = array_slice(docFamily(), 0, 2); // Andi is gone

            $errors = docErrors(docKk($newer, '2026-02-01'));

            expect($errors)->toHaveKey('departures')->and($errors['departures'][0])->toContain('ANDI SANTOSO')
                ->and(FamilyCardMember::whereNull('left_on')->count())->toBe(3);
        });

        it('closes the membership of someone who died and records the death', function () {
            $card = docExistingFamily();
            $andi = Person::where('nik', DOC_ANDI)->first();
            $resident = Resident::factory()->create(['person_id' => $andi->id, 'household_unit_id' => docUnit()]);
            Mutation::factory()->create(['resident_id' => $resident->id, 'type' => 'initial', 'occurred_on' => '2027-01-01', 'to_household_unit_id' => $resident->household_unit_id]);

            $result = docApply(docKk(array_slice(docFamily(), 0, 2), '2026-02-01', [
                'departures' => [['person_id' => $andi->id, 'action' => 'leave', 'reason' => 'death', 'left_on' => '2027-08-01', 'mutation' => ['type' => 'death', 'occurred_on' => '2027-08-01']]],
            ]));

            $membership = FamilyCardMember::where('person_id', $andi->id)->first();
            expect($membership->left_on->toDateString())->toBe('2027-08-01')->and($membership->leave_reason)->toBe(LeaveReason::Death)
                ->and($resident->fresh()->status)->toBe(ResidentStatus::Deceased)
                ->and($card->currentMembers()->count())->toBe(2)
                ->and($result->warnings)->toBe([]);
        });

        it('warns when a resident leaves the KK without a matching mutation', function () {
            docExistingFamily();
            $andi = Person::where('nik', DOC_ANDI)->first();
            Resident::factory()->create(['person_id' => $andi->id]);

            $result = docApply(docKk(array_slice(docFamily(), 0, 2), '2026-02-01', [
                'departures' => [['person_id' => $andi->id, 'action' => 'leave', 'reason' => 'moved', 'left_on' => '2027-08-01']],
            ]));

            expect(array_map(fn ($w) => $w->code, $result->warnings))->toBe(['departure_without_mutation']);
        });

        it('lets someone stay when the scan simply missed them', function () {
            docExistingFamily();
            $andi = Person::where('nik', DOC_ANDI)->first();

            docApply(docKk(array_slice(docFamily(), 0, 2), '2026-02-01', ['departures' => [['person_id' => $andi->id, 'action' => 'keep']]]));

            expect($andi->fresh()->currentMembership)->not->toBeNull();
        });

        it('rejects answers about people who are not missing', function () {
            docExistingFamily();
            $budi = Person::where('nik', DOC_BUDI)->first();

            expect(docErrors(docKk(docFamily(), '2026-02-01', ['departures' => [['person_id' => $budi->id, 'action' => 'keep']]])))->toHaveKey('departures');
        });

        it('adds a new member such as a newborn', function () {
            $card = docExistingFamily();
            $members = [...docFamily(), ['fields' => ['full_name' => 'DEWI SANTOSO', 'sex' => 'female', 'birth_date' => '2027-08-01'], 'relationship' => 'child', 'sequence' => 4]];

            docApply(docKk($members, '2026-02-01'));

            expect($card->currentMembers()->count())->toBe(4)->and(Person::where('full_name', 'DEWI SANTOSO')->whereNull('nik')->exists())->toBeTrue();
        });

        it('changes who heads the family when the old head is demoted in the same KK', function () {
            $card = docExistingFamily();
            $siti = Person::where('nik', DOC_SITI)->first();

            docApply(docKk([
                ['fields' => docBudi(), 'relationship' => 'husband', 'sequence' => 2],
                ['fields' => docSiti(), 'relationship' => 'head', 'sequence' => 1],
                ['fields' => docAndi(), 'relationship' => 'child', 'sequence' => 3],
            ], '2026-02-01', card: ['fields' => ['head_name' => 'SITI AMINAH']]));

            expect($card->fresh()->head_person_id)->toBe($siti->id)->and($card->fresh()->head_name)->toBe('SITI AMINAH');
        });

        it('lets a head who left be replaced', function () {
            $card = docExistingFamily();
            $budi = Person::where('nik', DOC_BUDI)->first();

            docApply(docKk([
                ['fields' => docSiti(), 'relationship' => 'head', 'sequence' => 1],
                ['fields' => docAndi(), 'relationship' => 'child', 'sequence' => 2],
            ], '2026-02-01', ['departures' => [['person_id' => $budi->id, 'action' => 'leave', 'reason' => 'divorce', 'left_on' => '2027-07-01']]], ['fields' => ['head_name' => 'SITI AMINAH']]));

            expect($card->fresh()->head_person_id)->toBe(Person::where('nik', DOC_SITI)->first()->id);
        });

        it('needs a reason when someone is still on another card', function () {
            $old = FamilyCard::factory()->create();
            $siti = Person::factory()->create(['nik' => DOC_SITI, 'full_name' => 'SITI AMINAH', 'sex' => 'female', 'birth_date' => '1990-05-17']);
            FamilyCardMember::factory()->create(['family_card_id' => $old->id, 'person_id' => $siti->id, 'joined_on' => '2000-01-01']);

            $input = docKk(docFamily());
            expect(docErrors($input))->toHaveKey('members.1.leave_previous')->and(FamilyCard::count())->toBe(1);

            $input['members'][1]['leave_previous'] = ['reason' => 'marriage', 'left_on' => '2027-05-01'];
            docApply($input);

            expect($siti->fresh()->currentMembership->family_card_id)->not->toBe($old->id)
                ->and(FamilyCardMember::where('family_card_id', $old->id)->first()->leave_reason)->toBe(LeaveReason::Marriage);
        });
    });
});

describe('a KIA', function () {
    function docKia(array $fields, array $card = ['family_card_number' => '9901010101010001', 'head_name' => 'BUDI SANTOSO', 'address' => 'GG. MAWAR 3'], ?string $issuedOn = '2026-03-01', array $subject = []): array
    {
        return ['document_type' => 'kia', 'issued_on' => $issuedOn, 'person' => ['fields' => $fields, ...$subject], 'card' => ['fields' => $card]];
    }

    it('creates a partial card and links the child without a role', function () {
        $result = docApply(docKia(docAndi(['birth_certificate_number' => 'AKTA-1'])));

        $member = FamilyCardMember::where('person_id', $result->persons[0]->id)->firstOrFail();
        expect($result->card->is_partial)->toBeTrue()->and($result->card->issued_on)->toBeNull()
            ->and($member->relationship)->toBeNull()
            ->and($result->persons[0]->birth_certificate_number)->toBe('AKTA-1')
            ->and($result->documents[0]->document_type->value)->toBe('kia')->and($result->documents[0]->family_card_id)->toBeNull();
    });

    it('does not edit a header we already have', function () {
        $card = FamilyCard::factory()->create(['family_card_number' => '9901010101010001', 'head_name' => 'BUDI SANTOSO', 'address' => 'ORIGINAL', 'issued_on' => '2025-01-01']);

        docApply(docKia(docAndi(), ['family_card_number' => '9901010101010001', 'head_name' => 'SOMEONE', 'address' => 'KIA ADDRESS']));

        expect($card->fresh()->address)->toBe('ORIGINAL')->and($card->currentMembers()->count())->toBe(1);
    });

    it('warns and leaves a child alone who is on another card', function () {
        $other = FamilyCard::factory()->create();
        $andi = Person::factory()->create(['nik' => DOC_ANDI, 'full_name' => 'ANDI SANTOSO', 'birth_date' => '2015-01-01', 'sex' => 'male']);
        FamilyCardMember::factory()->create(['family_card_id' => $other->id, 'person_id' => $andi->id]);

        $result = docApply(docKia(docAndi()));

        expect(array_map(fn ($w) => $w->code, $result->warnings))->toBe(['card_differs'])
            ->and($andi->fresh()->currentMembership->family_card_id)->toBe($other->id);
    });

    it('works without a card number: only the person is applied', function () {
        $result = docApply(docKia(docAndi(), ['head_name' => 'BUDI SANTOSO']));

        expect($result->card)->toBeNull()->and(FamilyCard::count())->toBe(0)->and(Person::count())->toBe(1);
    });

    it('removes the child from the KIA checklist', function () {
        $andi = Person::factory()->create(['nik' => DOC_ANDI, 'full_name' => 'ANDI SANTOSO', 'birth_date' => '2015-01-01', 'sex' => 'male']);
        $resident = Resident::factory()->create(['person_id' => $andi->id]);
        expect(DocumentChecklist::forResident($resident))->toContain('kia_missing');

        docApply(docKia(docAndi()));

        expect(DocumentChecklist::forResident($resident))->not->toContain('kia_missing');
    });
});

describe('the review', function () {
    it('shows matching, differences and missing members without saving anything', function () {
        docApply(docKk(docFamily(), '2025-01-01'));
        $before = [Person::count(), PersonDocument::count(), FamilyCardMember::count(), Activity::count()];

        $plan = (new ReviewDocument)->execute(docKk(
            [['fields' => docBudi(['occupation' => 'PETANI']), 'relationship' => 'head'], ['fields' => docSiti(), 'relationship' => 'wife']],
            '2026-02-01', card: ['fields' => ['address' => 'GG. MAWAR 9']],
        ));

        expect([Person::count(), PersonDocument::count(), FamilyCardMember::count(), Activity::count()])->toBe($before)
            ->and($plan['card']['status'])->toBe('matched')
            ->and($plan['card']['changes'][0])->toMatchArray(['field' => 'address', 'old' => 'GG. MAWAR 3', 'new' => 'GG. MAWAR 9', 'default' => 'new'])
            ->and($plan['subjects'][0]['match']['status'])->toBe('matched')->and($plan['subjects'][0]['match']['by'])->toBe('nik')
            ->and($plan['subjects'][0]['changes'][0])->toMatchArray(['field' => 'occupation', 'old' => 'GURU', 'new' => 'PETANI', 'default' => 'new', 'label' => 'Pekerjaan'])
            ->and($plan['subjects'][0]['membership'])->toBe('update')
            ->and(array_column($plan['missing_members'], 'full_name'))->toBe(['ANDI SANTOSO']);
    });

    it('reports new people, ambiguity and the NIK warnings', function () {
        Person::factory()->create(['nik' => DOC_SITI, 'full_name' => 'BUDI SANTOSO', 'birth_date' => '1990-05-17']);

        $plan = (new ReviewDocument)->execute(docKk([
            ['fields' => docBudi()],
            ['fields' => docAndi(['birth_date' => '2015-01-02'])],
        ]));

        expect($plan['subjects'][0]['match']['status'])->toBe('ambiguous')->and($plan['subjects'][0]['match']['candidates'])->toHaveCount(1)
            ->and($plan['subjects'][1]['match']['status'])->toBe('new')
            ->and($plan['subjects'][1]['warnings'][0]['code'])->toBe('nik_birthdate_mismatch')
            ->and($plan['card']['status'])->toBe('new');
    });

    it('suggests "in this RT" only when RT, RW and village match the settings', function () {
        $inRt = (new ReviewDocument)->execute(docKk([['fields' => docBudi()]]));
        $elsewhere = (new ReviewDocument)->execute(docKk([['fields' => docBudi()]], card: ['fields' => ['rt' => '007']]));
        $ktp = (new ReviewDocument)->execute(docKtp(docBudi(), subject: ['address' => ['rt' => '3', 'rw' => '05', 'village' => 'SUKAMAJU']]));
        $ktpNoHint = (new ReviewDocument)->execute(docKtp(docBudi()));

        expect($inRt['subjects'][0]['suggested_legal_address'])->toBe('in_rt')
            ->and($elsewhere['subjects'][0]['suggested_legal_address'])->toBeNull()
            ->and($ktp['subjects'][0]['suggested_legal_address'])->toBe('in_rt') // leading zeros and case do not matter
            ->and($ktpNoHint['subjects'][0]['suggested_legal_address'])->toBeNull();
    });
});

it('leaves one audit event that holds no personal data from the document', function () {
    docApply(docKk(docFamily()));

    $log = Activity::where('event', 'document_applied')->firstOrFail();

    expect($log->causer_id)->toBe($this->actor->id)->and($log->properties['document_type'])->toBe('kk')->and($log->properties['people'])->toBe(3)
        ->and($log->properties['new_people'])->toBe(3)
        ->and(json_encode($log->properties))->not->toContain('BUDI')->not->toContain(DOC_BUDI);
});
