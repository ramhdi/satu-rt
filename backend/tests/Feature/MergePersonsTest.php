<?php

use App\Actions\FamilyCards\AddFamilyCardMember;
use App\Actions\Persons\MergePersons;
use App\Models\FamilyCard;
use App\Models\FamilyCardMember;
use App\Models\Person;
use App\Models\PersonDocument;
use App\Models\Resident;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

function mergeFails(Closure $action): string
{
    try {
        $action();
    } catch (ValidationException $e) {
        return collect($e->errors())->flatten()->first();
    }

    throw new RuntimeException('Expected a validation error.');
}

it('merges a newborn registered without NIK with the person later scanned from a KTP', function () {
    // A: the newborn (resident, on the KK, no NIK). B: created from a KTP scan, has the NIK.
    $a = Person::factory()->withoutNik()->create(['full_name' => 'ANDI', 'occupation' => null]);
    $b = Person::factory()->create(['full_name' => 'ANDI', 'occupation' => 'PELAJAR', 'field_sources' => ['nik' => ['doc' => 'ktp', 'issued_on' => '2027-05-01'], 'occupation' => ['doc' => 'ktp', 'issued_on' => '2027-05-01']]]);
    $nik = $b->nik;
    $resident = Resident::factory()->create(['person_id' => $a->id]);
    $card = FamilyCard::factory()->create();
    $member = (new AddFamilyCardMember)->execute($card, $a, ['relationship' => 'child']);
    $doc = PersonDocument::factory()->create(['person_id' => $b->id, 'document_type' => 'ktp']);

    $kept = (new MergePersons)->execute($a, $b);

    expect($kept->is($a))->toBeTrue()
        ->and($kept->nik)->toBe($nik) // filled from the duplicate
        ->and($kept->occupation)->toBe('PELAJAR')
        ->and($kept->field_sources['nik']['doc'])->toBe('ktp')
        ->and(Person::find($b->id))->toBeNull()
        ->and($resident->fresh()->person_id)->toBe($a->id)
        ->and($member->fresh()->person_id)->toBe($a->id)
        ->and($doc->fresh()->person_id)->toBe($a->id);
});

it('prefers the kept values, except for fields named to take from the duplicate', function () {
    $keep = Person::factory()->create(['full_name' => 'SITI AMINAH', 'birth_place' => 'BANDUNG', 'occupation' => 'GURU', 'nik' => '9901015705900002']);
    $dup = Person::factory()->create(['full_name' => 'SITI AMINA', 'birth_place' => 'JAKARTA', 'occupation' => 'PETANI', 'nik' => '9901015705900009']);

    $kept = (new MergePersons)->execute($keep, $dup, ['nik', 'occupation']);

    expect($kept->full_name)->toBe('SITI AMINAH')->and($kept->birth_place)->toBe('BANDUNG')
        ->and($kept->occupation)->toBe('PETANI')->and($kept->nik)->toBe('9901015705900009');
});

it('lets the kept person take over a NIK the duplicate held, despite the unique index', function () {
    $keep = Person::factory()->withoutNik()->create();
    $dup = Person::factory()->create(['nik' => '9901015705900002']);

    expect((new MergePersons)->execute($keep, $dup)->nik)->toBe('9901015705900002');
});

it('repoints cards whose head was the duplicate', function () {
    $keep = Person::factory()->create();
    $dup = Person::factory()->create();
    $card = FamilyCard::factory()->create();
    (new AddFamilyCardMember)->execute($card, $dup, ['relationship' => 'head']);

    (new MergePersons)->execute($keep, $dup);

    expect($card->fresh()->head_person_id)->toBe($keep->id)
        ->and($card->currentMembers()->first()->person_id)->toBe($keep->id);
});

it('keeps one row when both were listed on the same card', function () {
    $keep = Person::factory()->create();
    $dup = Person::factory()->create();
    $card = FamilyCard::factory()->create();
    (new AddFamilyCardMember)->execute($card, $keep, ['relationship' => 'child']);
    FamilyCardMember::factory()->create(['family_card_id' => $card->id, 'person_id' => $dup->id, 'relationship' => 'child']);

    (new MergePersons)->execute($keep, $dup);

    expect(FamilyCardMember::where('family_card_id', $card->id)->count())->toBe(1)
        ->and($keep->fresh()->currentMembership->family_card_id)->toBe($card->id);
});

it('hands the head role to the kept person when the duplicate was head and both sat on the card', function () {
    $keep = Person::factory()->create();
    $dup = Person::factory()->create();
    $card = FamilyCard::factory()->create();
    (new AddFamilyCardMember)->execute($card, $dup, ['relationship' => 'head', 'sequence' => 1]);
    FamilyCardMember::factory()->create(['family_card_id' => $card->id, 'person_id' => $keep->id, 'relationship' => null]);

    (new MergePersons)->execute($keep, $dup);

    $members = FamilyCardMember::where('family_card_id', $card->id)->get();
    expect($members)->toHaveCount(1)
        ->and($members->first()->person_id)->toBe($keep->id)
        ->and($members->first()->relationship->value)->toBe('head')
        ->and($members->first()->sequence)->toBe(1)
        ->and($card->fresh()->head_person_id)->toBe($keep->id);
});

it('keeps the kept person\'s own role when the duplicate was not the head', function () {
    $keep = Person::factory()->create();
    $dup = Person::factory()->create();
    $card = FamilyCard::factory()->create();
    (new AddFamilyCardMember)->execute($card, $keep, ['relationship' => 'wife']);
    FamilyCardMember::factory()->create(['family_card_id' => $card->id, 'person_id' => $dup->id, 'relationship' => 'child']);

    (new MergePersons)->execute($keep, $dup);

    expect(FamilyCardMember::where('family_card_id', $card->id)->sole()->relationship->value)->toBe('wife');
});

it('keeps the duplicate\'s current row when the kept person was only a former member of that card', function () {
    $keep = Person::factory()->create();
    $dup = Person::factory()->create();
    $card = FamilyCard::factory()->create();
    FamilyCardMember::factory()->left('2020-01-01', 'moved')->create(['family_card_id' => $card->id, 'person_id' => $keep->id]);
    FamilyCardMember::factory()->create(['family_card_id' => $card->id, 'person_id' => $dup->id]);

    (new MergePersons)->execute($keep, $dup);

    expect($keep->fresh()->currentMembership)->not->toBeNull()
        ->and($keep->memberships()->count())->toBe(2);
});

it('moves a former membership of the duplicate to the kept person', function () {
    $keep = Person::factory()->create();
    $dup = Person::factory()->create();
    FamilyCardMember::factory()->left('2020-01-01', 'marriage')->create(['person_id' => $dup->id]);

    (new MergePersons)->execute($keep, $dup);

    expect($keep->memberships()->count())->toBe(1)->and($keep->currentMembership)->toBeNull();
});

it('refuses when both are residents, or sit on different cards, or the same person is given twice', function () {
    [$a, $b] = Person::factory()->count(2)->create()->all();
    Resident::factory()->create(['person_id' => $a->id]);
    Resident::factory()->create(['person_id' => $b->id]);
    expect(mergeFails(fn () => (new MergePersons)->execute($a, $b)))->toContain('warga');

    [$c, $d] = Person::factory()->count(2)->create()->all();
    (new AddFamilyCardMember)->execute(FamilyCard::factory()->create(), $c);
    (new AddFamilyCardMember)->execute(FamilyCard::factory()->create(), $d);
    expect(mergeFails(fn () => (new MergePersons)->execute($c, $d)))->toContain('Kartu Keluarga yang berbeda');

    expect(mergeFails(fn () => (new MergePersons)->execute($a, $a)))->toContain('dirinya sendiri');
    expect(Person::count())->toBe(4); // nothing was merged
});

it('rejects unknown field names', function () {
    [$a, $b] = Person::factory()->count(2)->create()->all();

    expect(mergeFails(fn () => (new MergePersons)->execute($a, $b, ['password'])))->toContain('password');
});

it('is atomic: a refused merge leaves everything as it was', function () {
    [$a, $b] = Person::factory()->count(2)->create()->all();
    $doc = PersonDocument::factory()->create(['person_id' => $b->id]);
    Resident::factory()->create(['person_id' => $a->id]);
    Resident::factory()->create(['person_id' => $b->id]);

    mergeFails(fn () => (new MergePersons)->execute($a, $b));

    expect($doc->fresh()->person_id)->toBe($b->id)->and(Person::find($b->id))->not->toBeNull();
});

it('leaves an audit event describing what moved', function () {
    $keep = Person::factory()->create();
    $dup = Person::factory()->create();
    PersonDocument::factory()->create(['person_id' => $dup->id]);

    (new MergePersons)->execute($keep, $dup);

    $log = Activity::where('event', 'persons_merged')->firstOrFail();
    expect($log->subject_id)->toBe($keep->id)
        ->and($log->properties['duplicate_id'])->toBe($dup->id)
        ->and($log->properties['documents_moved'])->toBe(1);
});
