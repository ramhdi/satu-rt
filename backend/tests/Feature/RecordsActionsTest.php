<?php

use App\Actions\FamilyCards\AddFamilyCardMember;
use App\Actions\FamilyCards\DeleteFamilyCard;
use App\Actions\FamilyCards\EndFamilyCardMembership;
use App\Actions\FamilyCards\MoveMemberToCard;
use App\Actions\FamilyCards\SaveFamilyCard;
use App\Actions\FamilyCards\UpdateFamilyCardMember;
use App\Actions\Persons\DeletePerson;
use App\Actions\Persons\SavePerson;
use App\Actions\Residents\DeleteResident;
use App\Actions\Residents\RegisterResident;
use App\Actions\Residents\UpdateResident;
use App\Actions\Support\SaveResult;
use App\Actions\Units\DeleteHouseholdUnit;
use App\Actions\Units\SaveHouseholdUnit;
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
use App\Support\Nik;
use App\Support\Warning;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-09-15 10:00', 'Asia/Jakarta'));
});

function recFails(Closure $action, string $field): string
{
    try {
        $action();
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey($field);

        return $e->errors()[$field][0];
    }

    throw new RuntimeException('Expected a validation error on '.$field);
}

function recWarningCodes(SaveResult $result): array
{
    return array_map(fn (Warning $w) => $w->code, $result->warnings);
}

describe('household units', function () {
    it('creates and edits a unit', function () {
        $result = (new SaveHouseholdUnit)->execute(['address' => 'Gg. Mawar, RT 03', 'label' => 'Rumah Pak Budi', 'latitude' => -6.2, 'longitude' => 106.8]);
        $unit = $result->model;

        (new SaveHouseholdUnit)->execute(['owner_name' => 'Budi'], $unit);

        expect($unit->fresh()->owner_name)->toBe('Budi')->and($unit->fresh()->address)->toBe('Gg. Mawar, RT 03')->and($result->warnings)->toBe([]);
    });

    it('warns, but does not block, about the same address and label', function () {
        $first = (new SaveHouseholdUnit)->execute(['address' => 'Gg. Mawar', 'label' => 'Rumah Hijau'])->model;

        $second = (new SaveHouseholdUnit)->execute(['address' => 'GG. MAWAR', 'label' => 'rumah hijau']);

        expect(recWarningCodes($second))->toBe(['duplicate_unit'])
            ->and($second->warnings[0]->context['unit_ids'])->toBe([$first->id])
            ->and(HouseholdUnit::count())->toBe(2);
        // Same address, a different label tells the houses apart: no warning.
        expect((new SaveHouseholdUnit)->execute(['address' => 'Gg. Mawar', 'label' => 'Warung'])->warnings)->toBe([]);
    });

    it('validates input, including a lone latitude', function () {
        recFails(fn () => (new SaveHouseholdUnit)->execute([]), 'address');
        recFails(fn () => (new SaveHouseholdUnit)->execute(['address' => 'X', 'latitude' => 100, 'longitude' => 1]), 'latitude');
        recFails(fn () => (new SaveHouseholdUnit)->execute(['address' => 'X', 'latitude' => -6.2]), 'latitude');
    });

    it('cannot be deleted while someone lives there', function () {
        $unit = HouseholdUnit::factory()->create();
        $resident = Resident::factory()->create(['household_unit_id' => $unit->id]);

        recFails(fn () => (new DeleteHouseholdUnit)->execute($unit), 'unit');

        $resident->update(['status' => ResidentStatus::MovedOut, 'household_unit_id' => null]);
        (new DeleteHouseholdUnit)->execute($unit);
        expect(HouseholdUnit::find($unit->id))->toBeNull();
    });
});

describe('persons', function () {
    $valid = fn (array $o = []) => array_merge(['full_name' => 'SITI AMINAH', 'sex' => 'female', 'birth_date' => '1990-05-17'], $o);

    it('creates a person without NIK and marks the entered fields as manually sourced', function () use ($valid) {
        $person = (new SavePerson)->execute($valid(['occupation' => 'GURU']))->model;

        expect($person->nik)->toBeNull()
            ->and($person->field_sources)->toHaveKeys(['full_name', 'sex', 'birth_date', 'occupation'])
            ->and($person->field_sources['occupation'])->toBe(['doc' => 'manual', 'issued_on' => null])
            ->and($person->field_sources)->not->toHaveKey('religion');
    });

    it('re-marks only the fields that really changed on edit', function () use ($valid) {
        $person = (new SavePerson)->execute($valid())->model;
        $person->forceFill(['field_sources' => ['full_name' => ['doc' => 'ktp', 'issued_on' => '2025-03-01'], 'sex' => ['doc' => 'ktp', 'issued_on' => '2025-03-01']]])->save();

        (new SavePerson)->execute(['full_name' => 'SITI AMINAH', 'occupation' => 'PETANI'], $person);

        $sources = $person->fresh()->field_sources;
        expect($sources['full_name']['doc'])->toBe('ktp') // unchanged value keeps its source
            ->and($sources['sex']['doc'])->toBe('ktp')
            ->and($sources['occupation'])->toBe(['doc' => 'manual', 'issued_on' => null]);
    });

    it('blocks a duplicate NIK and names the existing person', function () use ($valid) {
        $existing = (new SavePerson)->execute($valid(['nik' => '9901015705900002']))->model;

        try {
            (new SavePerson)->execute($valid(['full_name' => 'ORANG LAIN', 'nik' => '9901015705900002']));
        } catch (DuplicateRecordException $e) {
            expect($e->existingType)->toBe('Person')->and($e->existingId)->toBe($existing->id)
                ->and($e->errors()['nik'][0])->toContain('SITI AMINAH');

            return;
        }

        throw new RuntimeException('Expected DuplicateRecordException');
    });

    it('blocks changing a NIK to one that is taken, but not saving your own', function () use ($valid) {
        $a = (new SavePerson)->execute($valid(['nik' => '9901015705900002']))->model;
        $b = (new SavePerson)->execute($valid(['full_name' => 'B', 'nik' => '9901011705900001', 'sex' => 'male']))->model;

        expect(fn () => (new SavePerson)->execute(['nik' => $a->nik], $b))->toThrow(DuplicateRecordException::class);
        expect((new SavePerson)->execute(['nik' => $a->nik, 'occupation' => 'GURU'], $a)->model->occupation)->toBe('GURU');
    });

    it('frees a NIK when its person is deleted', function () use ($valid) {
        $first = (new SavePerson)->execute($valid(['nik' => '9901015705900002']))->model;
        (new DeletePerson)->execute($first);

        expect((new SavePerson)->execute($valid(['nik' => '9901015705900002']))->model->exists)->toBeTrue();
    });

    it('rejects a malformed NIK instead of padding it', function (string $nik) use ($valid) {
        recFails(fn () => (new SavePerson)->execute($valid(['nik' => $nik])), 'nik');
    })->with(['short' => '123', 'letters' => '99010157059000AB', 'long' => '99010157059000021']);

    it('saves inconsistent NIK data but warns, with Indonesian messages', function () use ($valid) {
        // NIK says born 17-05-1990, male; the form says 18-05-1990, female.
        $result = (new SavePerson)->execute($valid(['nik' => '9901011705900001', 'birth_date' => '1990-05-18']));

        expect($result->model->exists)->toBeTrue()
            ->and(recWarningCodes($result))->toBe([Nik::BIRTHDATE_MISMATCH, Nik::SEX_MISMATCH])
            ->and($result->warnings[0]->message)->toContain('Tanggal lahir');
    });

    it('warns about a likely duplicate by name and birth date, unless both have different NIKs', function () use ($valid) {
        $first = (new SavePerson)->execute($valid())->model;

        $second = (new SavePerson)->execute($valid(['full_name' => 'siti aminah']));
        expect(recWarningCodes($second))->toBe(['possible_duplicate_person'])
            ->and($second->warnings[0]->context['person_ids'])->toBe([$first->id]);

        $a = (new SavePerson)->execute($valid(['full_name' => 'TWIN', 'nik' => '9901015705900002']))->model;
        $b = (new SavePerson)->execute($valid(['full_name' => 'TWIN', 'nik' => '9901015705900003']));
        expect($b->warnings)->toBe([])->and($a->exists)->toBeTrue(); // two real NIKs: different people
    });

    it('validates fields and enums', function () use ($valid) {
        recFails(fn () => (new SavePerson)->execute([]), 'full_name');
        recFails(fn () => (new SavePerson)->execute($valid(['sex' => 'other'])), 'sex');
        recFails(fn () => (new SavePerson)->execute($valid(['religion' => 'jedi'])), 'religion');
        recFails(fn () => (new SavePerson)->execute($valid(['marital_status' => 'complicated'])), 'marital_status');
        recFails(fn () => (new SavePerson)->execute($valid(['birth_date' => '2027-09-16'])), 'birth_date');
        recFails(fn () => (new SavePerson)->execute($valid(['birth_date' => '17/05/1990'])), 'birth_date');
    });

    it('is not deletable while it is a resident, on a card or has documents', function () {
        $resident = Resident::factory()->create();
        recFails(fn () => (new DeletePerson)->execute($resident->person), 'person');

        $onCard = Person::factory()->create();
        FamilyCardMember::factory()->create(['person_id' => $onCard->id]);
        recFails(fn () => (new DeletePerson)->execute($onCard), 'person');

        $withDoc = Person::factory()->create();
        PersonDocument::factory()->create(['person_id' => $withDoc->id]);
        recFails(fn () => (new DeletePerson)->execute($withDoc), 'person');

        $free = Person::factory()->create();
        (new DeletePerson)->execute($free);
        expect(Person::find($free->id))->toBeNull();
    });
});

describe('family cards', function () {
    $card = fn (array $o = []) => array_merge(['head_name' => 'BUDI SANTOSO', 'address' => 'GG. MAWAR 3', 'family_card_number' => '9901010101010001'], $o);

    it('creates and edits a card', function () use ($card) {
        $model = (new SaveFamilyCard)->execute($card(['rt' => '003', 'rw' => '005']))->model;

        (new SaveFamilyCard)->execute(['postal_code' => '12345', 'is_partial' => true], $model);

        expect($model->fresh()->postal_code)->toBe('12345')->and($model->fresh()->is_partial)->toBeTrue();
    });

    it('blocks a duplicate KK number and names the existing card', function () use ($card) {
        $existing = (new SaveFamilyCard)->execute($card())->model;

        try {
            (new SaveFamilyCard)->execute($card(['head_name' => 'LAIN']));
        } catch (DuplicateRecordException $e) {
            expect($e->existingType)->toBe('FamilyCard')->and($e->existingId)->toBe($existing->id)
                ->and($e->errors()['family_card_number'][0])->toContain('BUDI SANTOSO');

            return;
        }

        throw new RuntimeException('Expected DuplicateRecordException');
    });

    it('allows several cards without a number and validates the number', function () use ($card) {
        (new SaveFamilyCard)->execute($card(['family_card_number' => null]));
        (new SaveFamilyCard)->execute($card(['family_card_number' => null]));

        expect(FamilyCard::whereNull('family_card_number')->count())->toBe(2);
        recFails(fn () => (new SaveFamilyCard)->execute($card(['family_card_number' => '123'])), 'family_card_number');
        recFails(fn () => (new SaveFamilyCard)->execute($card(['head_person_id' => (string) Str::uuid7()])), 'head_person_id');
        recFails(fn () => (new SaveFamilyCard)->execute([]), 'head_name');
    });

    it('is deleted with its memberships, unless a document was recorded against it', function () {
        $card = FamilyCard::factory()->create();
        FamilyCardMember::factory()->create(['family_card_id' => $card->id]);
        (new DeleteFamilyCard)->execute($card);
        expect(FamilyCard::find($card->id))->toBeNull()->and(FamilyCardMember::count())->toBe(0);

        $documented = FamilyCard::factory()->create();
        PersonDocument::factory()->create(['document_type' => 'kk', 'family_card_id' => $documented->id]);
        recFails(fn () => (new DeleteFamilyCard)->execute($documented), 'family_card');
    });
});

describe('family card memberships', function () {
    it('adds members and tracks the head on the card', function () {
        $card = FamilyCard::factory()->create();
        [$father, $child] = Person::factory()->count(2)->create()->all();

        (new AddFamilyCardMember)->execute($card, $father, ['relationship' => 'head', 'sequence' => 1, 'joined_on' => '2020-01-01']);
        (new AddFamilyCardMember)->execute($card, $child, ['relationship' => 'child', 'sequence' => 2]);

        expect($card->fresh()->head_person_id)->toBe($father->id)->and($card->currentMembers()->count())->toBe(2);
    });

    it('allows one current membership per person and names the other card', function () {
        $first = FamilyCard::factory()->create(['head_name' => 'KELUARGA PERTAMA']);
        $second = FamilyCard::factory()->create();
        $person = Person::factory()->create();
        (new AddFamilyCardMember)->execute($first, $person);

        $message = recFails(fn () => (new AddFamilyCardMember)->execute($second, $person), 'person_id');

        expect($message)->toContain('KELUARGA PERTAMA');
        recFails(fn () => (new AddFamilyCardMember)->execute($first, $person), 'person_id');
    });

    it('allows one current head per card', function () {
        $card = FamilyCard::factory()->create();
        [$a, $b] = Person::factory()->count(2)->create()->all();
        (new AddFamilyCardMember)->execute($card, $a, ['relationship' => 'head']);

        $message = recFails(fn () => (new AddFamilyCardMember)->execute($card, $b, ['relationship' => 'head']), 'relationship');
        expect($message)->toContain($a->full_name);
    });

    it('changes a head by demoting the old one first, and the card follows', function () {
        $card = FamilyCard::factory()->create();
        [$a, $b] = Person::factory()->count(2)->create()->all();
        $headMember = (new AddFamilyCardMember)->execute($card, $a, ['relationship' => 'head']);
        $other = (new AddFamilyCardMember)->execute($card, $b, ['relationship' => 'child']);

        recFails(fn () => (new UpdateFamilyCardMember)->execute($other, ['relationship' => 'head']), 'relationship');

        (new UpdateFamilyCardMember)->execute($headMember, ['relationship' => 'parent']);
        (new UpdateFamilyCardMember)->execute($other, ['relationship' => 'head']);

        expect($card->fresh()->head_person_id)->toBe($b->id);
    });

    it('ends a membership with a reason and clears the head when the head leaves', function () {
        $card = FamilyCard::factory()->create();
        $person = Person::factory()->create();
        $member = (new AddFamilyCardMember)->execute($card, $person, ['relationship' => 'head', 'joined_on' => '2020-01-01']);

        $ended = (new EndFamilyCardMembership)->execute($member, '2027-06-01', 'death');

        expect($ended->left_on->toDateString())->toBe('2027-06-01')->and($ended->leave_reason)->toBe(LeaveReason::Death)
            ->and($card->fresh()->head_person_id)->toBeNull()->and($card->fresh()->head_name)->not->toBeNull();
        // History stays: the person can now join another card.
        (new AddFamilyCardMember)->execute(FamilyCard::factory()->create(), $person);
    });

    it('validates leaving', function () {
        $member = (new AddFamilyCardMember)->execute(FamilyCard::factory()->create(), Person::factory()->create(), ['joined_on' => '2020-01-01']);

        recFails(fn () => (new EndFamilyCardMembership)->execute($member, '2019-12-31', 'moved'), 'left_on');
        recFails(fn () => (new EndFamilyCardMembership)->execute($member, '2027-09-16', 'moved'), 'left_on');
        recFails(fn () => (new EndFamilyCardMembership)->execute($member, '2027-06-01', 'vacation'), 'leave_reason');

        (new EndFamilyCardMembership)->execute($member, '2027-06-01', 'moved');
        recFails(fn () => (new EndFamilyCardMembership)->execute($member, '2027-06-02', 'moved'), 'member');
    });

    it('moves a member to another card on a date, ending and starting in one step', function () {
        $old = FamilyCard::factory()->create();
        $new = FamilyCard::factory()->create();
        $bride = Person::factory()->create();
        (new AddFamilyCardMember)->execute($old, $bride, ['relationship' => 'child', 'joined_on' => '2000-01-01']);

        $member = (new MoveMemberToCard)->execute($bride, $new, '2027-05-01', LeaveReason::Marriage, ['relationship' => 'wife']);

        expect($member->family_card_id)->toBe($new->id)->and($member->joined_on->toDateString())->toBe('2027-05-01')
            ->and($bride->memberships()->count())->toBe(2)
            ->and($bride->currentMembership->family_card_id)->toBe($new->id)
            ->and(FamilyCardMember::where('family_card_id', $old->id)->first()->leave_reason)->toBe(LeaveReason::Marriage);
    });

    it('rolls the move back when the new membership is not allowed', function () {
        $old = FamilyCard::factory()->create();
        $new = FamilyCard::factory()->create();
        [$head, $mover] = Person::factory()->count(2)->create()->all();
        (new AddFamilyCardMember)->execute($new, $head, ['relationship' => 'head']);
        (new AddFamilyCardMember)->execute($old, $mover, ['joined_on' => '2000-01-01']);

        recFails(fn () => (new MoveMemberToCard)->execute($mover, $new, '2027-05-01', LeaveReason::Moved, ['relationship' => 'head']), 'relationship');

        expect($mover->fresh()->currentMembership->family_card_id)->toBe($old->id);
        recFails(fn () => (new MoveMemberToCard)->execute($mover, $old, '2027-05-01', LeaveReason::Moved), 'family_card');
        recFails(fn () => (new MoveMemberToCard)->execute(Person::factory()->create(), $new, '2027-05-01', LeaveReason::Moved), 'person_id');
    });
});

describe('resident updates', function () {
    it('edits resident fields but never status, house or person', function () {
        $unit = HouseholdUnit::factory()->create();
        $resident = Resident::factory()->create(['household_unit_id' => $unit->id]);
        $other = Person::factory()->create();

        (new UpdateResident)->execute($resident, [
            'phone' => '0812', 'living_arrangement' => 'rented_house',
            'status' => 'deceased', 'household_unit_id' => null, 'person_id' => $other->id,
        ]);

        $fresh = $resident->fresh();
        expect($fresh->phone)->toBe('0812')->and($fresh->living_arrangement->value)->toBe('rented_house')
            ->and($fresh->status)->toBe(ResidentStatus::Active)->and($fresh->household_unit_id)->toBe($unit->id)
            ->and($fresh->person_id)->not->toBe($other->id);
    });

    it('keeps "legal address elsewhere" and "lives here" consistent', function () {
        $away = Resident::factory()->create(['lives_here' => false, 'household_unit_id' => HouseholdUnit::factory()->create()->id]);

        recFails(fn () => (new UpdateResident)->execute($away, ['legal_address' => 'elsewhere']), 'lives_here');

        $updated = (new UpdateResident)->execute($away, ['legal_address' => 'elsewhere', 'lives_here' => true]);
        expect($updated->lives_here)->toBeTrue();
    });

    it('needs a house before someone away is marked as living here again', function () {
        $away = Resident::factory()->away()->create(['household_unit_id' => null]);

        recFails(fn () => (new UpdateResident)->execute($away, ['lives_here' => true]), 'lives_here');

        $away->update(['household_unit_id' => HouseholdUnit::factory()->create()->id]);
        expect((new UpdateResident)->execute($away, ['lives_here' => true])->lives_here)->toBeTrue();
    });

    it('validates values', function () {
        $resident = Resident::factory()->create();

        recFails(fn () => (new UpdateResident)->execute($resident, ['living_arrangement' => 'tent']), 'living_arrangement');
        recFails(fn () => (new UpdateResident)->execute($resident, ['expected_until' => 'soon']), 'expected_until');
    });
});

describe('deleting a resident', function () {
    it('tombstones the resident and its mutations, keeps the person, and leaves an audit trail', function () {
        Setting::current()->update(['go_live_date' => '2027-01-01']);
        $actor = User::factory()->create();
        $resident = (new RegisterResident)->execute(
            Person::factory()->create(),
            ['legal_address' => 'in_rt', 'living_arrangement' => 'own_home'],
            ['type' => 'initial', 'occurred_on' => '2027-01-01', 'to_household_unit_id' => HouseholdUnit::factory()->create()->id],
            $actor,
        );
        $personId = $resident->person_id;

        (new DeleteResident)->execute($resident, 'Salah input, orangnya tidak tinggal di sini');

        expect(Resident::find($resident->id))->toBeNull()->and(Mutation::count())->toBe(0)
            ->and(Mutation::withTrashed()->count())->toBe(1)
            ->and(Person::find($personId))->not->toBeNull()
            ->and(Activity::where('event', 'resident_deleted')->firstOrFail()->properties['reason'])->toContain('Salah input');
        // The person can be registered again, correctly.
        expect(Resident::factory()->create(['person_id' => $personId])->exists)->toBeTrue();
    });

    it('needs a reason', function () {
        recFails(fn () => (new DeleteResident)->execute(Resident::factory()->create(), ''), 'reason');
    });
});
