<?php

use App\Enums\DocumentType;
use App\Enums\MaritalStatus;
use App\Enums\MutationType;
use App\Enums\ResidentStatus;
use App\Enums\Sex;
use App\Models\FamilyCard;
use App\Models\FamilyCardMember;
use App\Models\HouseholdUnit;
use App\Models\Mutation;
use App\Models\Person;
use App\Models\PersonDocument;
use App\Models\Resident;
use App\Models\Setting;
use App\Support\Nik;

it('builds valid synthetic people whose NIK agrees with their data', function () {
    $people = Person::factory()->count(30)->create();

    foreach ($people as $person) {
        expect(Nik::warnings($person->nik, $person->birth_date, $person->sex))->toBe([]);
    }
});

it('casts enums, dates and the jsonb field_sources', function () {
    $person = Person::factory()->create([
        'marital_status' => MaritalStatus::MarriedRegistered,
        'field_sources' => ['occupation' => ['doc' => 'ktp', 'issued_on' => '2025-03-01']],
    ])->fresh();

    expect($person->sex)->toBeInstanceOf(Sex::class)
        ->and($person->marital_status)->toBe(MaritalStatus::MarriedRegistered)
        ->and($person->birth_date->format('Y-m-d'))->toBe($person->birth_date->toDateString())
        ->and($person->field_sources['occupation']['issued_on'])->toBe('2025-03-01')
        ->and($person->toArray()['birth_date'])->toMatch('/^\d{4}-\d{2}-\d{2}$/');
});

it('refuses to mass-assign the sync columns', function () {
    $person = Person::factory()->create(['version' => 99, 'sync_revision' => 99]);

    expect($person->version)->toBe(1)->and($person->sync_revision)->not->toBe(99);
});

it('wires the document and household relations', function () {
    $card = FamilyCard::factory()->create();
    $person = Person::factory()->create();
    FamilyCardMember::factory()->create(['family_card_id' => $card->id, 'person_id' => $person->id]);
    $document = PersonDocument::factory()->create(['person_id' => $person->id, 'document_type' => DocumentType::Kk, 'family_card_id' => $card->id]);

    expect($card->currentMembers)->toHaveCount(1)
        ->and($person->currentMembership->familyCard->is($card))->toBeTrue()
        ->and($person->documents->first()->is($document))->toBeTrue()
        ->and($document->recorder)->not->toBeNull()
        ->and($document->familyCard->is($card))->toBeTrue();
});

it('wires residents, units and mutations', function () {
    $unit = HouseholdUnit::factory()->create(['label' => null, 'address' => 'GG. MAWAR 3']);
    $active = Resident::factory()->create(['household_unit_id' => $unit->id]);
    Resident::factory()->create(['household_unit_id' => $unit->id, 'status' => ResidentStatus::MovedOut]);
    $mutation = Mutation::factory()->create(['resident_id' => $active->id, 'type' => MutationType::MoveIn, 'to_household_unit_id' => $unit->id]);

    expect($unit->displayName())->toBe('GG. MAWAR 3')
        ->and($unit->residents)->toHaveCount(2)
        ->and($unit->activeResidents)->toHaveCount(1)
        ->and($active->person)->toBeInstanceOf(Person::class)
        ->and($active->mutations->first()->is($mutation))->toBeTrue()
        ->and($mutation->toHouseholdUnit->is($unit))->toBeTrue()
        ->and($mutation->type)->toBe(MutationType::MoveIn)
        ->and($mutation->isVoided())->toBeFalse();

    $unit->update(['label' => 'Rumah Pak Budi']);
    expect($unit->displayName())->toBe('Rumah Pak Budi');
});

it('stamps real models with a version and revision', function () {
    $person = Person::factory()->create();
    $revision = $person->sync_revision;

    $person->update(['occupation' => 'PETANI']);

    expect($person->version)->toBe(2)->and($person->sync_revision)->toBeGreaterThan($revision);
});

it('keeps the settings singleton', function () {
    Setting::current()->update(['rt_number' => '003', 'go_live_date' => '2027-01-01']);

    expect(Setting::count())->toBe(1)
        ->and(Setting::current()->go_live_date->toDateString())->toBe('2027-01-01');
});
