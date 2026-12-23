<?php

use App\Models\FamilyCard;
use App\Models\FamilyCardMember;
use App\Models\HouseholdUnit;
use App\Models\Mutation;
use App\Models\Person;
use App\Models\Resident;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-09-15 10:00', 'Asia/Jakarta'));
    Setting::current()->update(['go_live_date' => '2027-01-01']);
    $this->head = User::factory()->head()->create();
    $this->secretary = User::factory()->secretary()->create();
    $this->treasurer = User::factory()->treasurer()->create();
});

/** A request builder carrying a fresh device token of this user (self-contained: does not rely on other test files). */
function recAs(User $user): TestCase
{
    $token = test()->postJson('/api/v1/auth/login', ['username' => $user->username, 'password' => 'password', 'device_name' => 'Test phone'])->assertOk()->json('token');
    app('auth')->forgetGuards();

    return test()->flushHeaders()->withToken($token);
}

function recAnon(): TestCase
{
    app('auth')->forgetGuards();

    return test()->flushHeaders();
}

describe('who may do what', function () {
    it('lets every active role read and only data-entry roles write', function () {
        $unit = HouseholdUnit::factory()->create();

        recAs(test()->treasurer)->getJson('/api/v1/household-units')->assertOk();
        recAs(test()->treasurer)->getJson("/api/v1/household-units/{$unit->id}")->assertOk();
        recAs(test()->treasurer)->postJson('/api/v1/household-units', ['address' => 'X'])->assertForbidden()->assertJson(['code' => 'forbidden']);
        recAs(test()->treasurer)->postJson('/api/v1/persons', ['full_name' => 'A', 'sex' => 'male'])->assertForbidden();
        recAs(test()->secretary)->postJson('/api/v1/household-units', ['address' => 'X'])->assertCreated();
    });

    it('keeps delete, void and merge for head and superuser', function () {
        $unit = HouseholdUnit::factory()->create();
        $keep = Person::factory()->create();
        $dup = Person::factory()->create();

        recAs(test()->secretary)->deleteJson("/api/v1/household-units/{$unit->id}")->assertForbidden();
        recAs(test()->secretary)->postJson("/api/v1/persons/{$keep->id}/merge", ['duplicate_id' => $dup->id])->assertForbidden();
        recAs(test()->head)->postJson("/api/v1/persons/{$keep->id}/merge", ['duplicate_id' => $dup->id])->assertOk();
        recAs(test()->head)->deleteJson("/api/v1/household-units/{$unit->id}")->assertNoContent();
    });

    it('needs a token and a changed password', function () {
        recAnon()->getJson('/api/v1/persons')->assertUnauthorized();
        recAnon()->postJson('/api/v1/documents/apply', [])->assertUnauthorized();

        $temp = User::factory()->secretary()->create(['must_change_password' => true]);
        recAs($temp)->getJson('/api/v1/persons')->assertForbidden()->assertJson(['code' => 'password_change_required']);
    });
});

describe('household units', function () {
    it('creates, lists, searches, updates and deletes', function () {
        $head = recAs(test()->head);
        $id = $head->postJson('/api/v1/household-units', ['address' => 'Gg. Mawar 3', 'label' => 'Rumah Hijau'])
            ->assertCreated()->assertJsonPath('data.display_name', 'Rumah Hijau')->assertJsonPath('warnings', [])->json('data.id');
        HouseholdUnit::factory()->create(['address' => 'Jl. Melati 1', 'label' => null]);

        recAs(test()->head)->getJson('/api/v1/household-units?search=mawar')->assertOk()->assertJsonCount(1, 'data');
        recAs(test()->head)->patchJson("/api/v1/household-units/{$id}", ['owner_name' => 'Pak Budi'])->assertOk()->assertJsonPath('data.owner_name', 'Pak Budi');
        recAs(test()->head)->deleteJson("/api/v1/household-units/{$id}")->assertNoContent();
        recAs(test()->head)->getJson("/api/v1/household-units/{$id}")->assertNotFound();
    });

    it('returns the duplicate warning with the saved unit', function () {
        HouseholdUnit::factory()->create(['address' => 'Gg. Mawar 3', 'label' => 'A']);

        recAs(test()->secretary)->postJson('/api/v1/household-units', ['address' => 'gg. mawar 3', 'label' => 'a'])
            ->assertCreated()->assertJsonPath('warnings.0.code', 'duplicate_unit');
    });

    it('lists vacant units and refuses to delete an occupied one', function () {
        $occupied = HouseholdUnit::factory()->create();
        $empty = HouseholdUnit::factory()->create();
        Resident::factory()->create(['household_unit_id' => $occupied->id]);

        recAs(test()->head)->getJson('/api/v1/household-units?vacant=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $empty->id);
        recAs(test()->head)->getJson("/api/v1/household-units/{$occupied->id}")->assertJsonPath('data.active_residents_count', 1);
        recAs(test()->head)->deleteJson("/api/v1/household-units/{$occupied->id}")->assertUnprocessable()->assertJsonValidationErrors('unit');
    });

    it('validates input', function () {
        recAs(test()->secretary)->postJson('/api/v1/household-units', [])->assertUnprocessable()->assertJsonValidationErrors('address');
    });
});

describe('persons', function () {
    it('creates a person with warnings, and names the owner of a duplicate NIK', function () {
        $body = ['full_name' => 'BUDI SANTOSO', 'sex' => 'male', 'birth_date' => '1990-05-18', 'nik' => '9901011705900001'];

        $first = recAs(test()->secretary)->postJson('/api/v1/persons', $body)->assertCreated()
            ->assertJsonPath('data.field_sources.full_name.doc', 'manual')
            ->assertJsonPath('warnings.0.code', 'nik_birthdate_mismatch');

        recAs(test()->secretary)->postJson('/api/v1/persons', $body)->assertUnprocessable()
            ->assertJson(['code' => 'duplicate_record', 'existing' => ['type' => 'Person', 'id' => $first->json('data.id')]])
            ->assertJsonValidationErrors('nik');
    });

    it('filters by NIK and searches by name', function () {
        Person::factory()->create(['full_name' => 'SITI AMINAH', 'nik' => '9901015705900002']);
        Person::factory()->create(['full_name' => 'BUDI']);

        recAs(test()->head)->getJson('/api/v1/persons?nik=9901015705900002')->assertJsonCount(1, 'data')->assertJsonPath('data.0.full_name', 'SITI AMINAH');
        recAs(test()->head)->getJson('/api/v1/persons?search=amin')->assertJsonCount(1, 'data');
    });

    it('shows a person with resident, membership and documents, and updates it', function () {
        $resident = Resident::factory()->create();
        FamilyCardMember::factory()->create(['person_id' => $resident->person_id]);

        recAs(test()->head)->getJson("/api/v1/persons/{$resident->person_id}")->assertOk()
            ->assertJsonPath('data.resident.id', $resident->id)->assertJsonStructure(['data' => ['current_membership', 'documents', 'field_sources', 'version']]);
        recAs(test()->secretary)->patchJson("/api/v1/persons/{$resident->person_id}", ['occupation' => 'GURU'])->assertOk()->assertJsonPath('data.occupation', 'GURU');
    });

    it('merges a duplicate into the kept person', function () {
        $keep = Person::factory()->withoutNik()->create();
        $dup = Person::factory()->create(['nik' => '9901015705900002']);

        recAs(test()->head)->postJson("/api/v1/persons/{$keep->id}/merge", ['duplicate_id' => $dup->id, 'take' => ['nik']])
            ->assertOk()->assertJsonPath('data.nik', '9901015705900002');
        recAs(test()->head)->postJson("/api/v1/persons/{$keep->id}/merge", ['duplicate_id' => $keep->id])->assertUnprocessable();
        recAs(test()->head)->postJson("/api/v1/persons/{$keep->id}/merge", [])->assertUnprocessable()->assertJsonValidationErrors('duplicate_id');
    });

    it('deletes a person entered by mistake', function () {
        $person = Person::factory()->create();

        recAs(test()->head)->deleteJson("/api/v1/persons/{$person->id}")->assertNoContent();
        recAs(test()->head)->deleteJson('/api/v1/persons/'.Resident::factory()->create()->person_id)->assertUnprocessable();
    });
});

describe('family cards and memberships', function () {
    it('creates a card, rejects a duplicate number naming the existing card, and filters by number', function () {
        $created = recAs(test()->secretary)->postJson('/api/v1/family-cards', ['family_card_number' => '9901010101010001', 'head_name' => 'BUDI', 'address' => 'GG 1'])->assertCreated();

        recAs(test()->secretary)->postJson('/api/v1/family-cards', ['family_card_number' => '9901010101010001', 'head_name' => 'LAIN', 'address' => 'GG 2'])
            ->assertUnprocessable()->assertJson(['code' => 'duplicate_record', 'existing' => ['type' => 'FamilyCard', 'id' => $created->json('data.id')]]);
        recAs(test()->head)->getJson('/api/v1/family-cards?number=9901010101010001')->assertJsonCount(1, 'data');
    });

    it('adds, edits, lists and ends members', function () {
        $card = FamilyCard::factory()->create();
        [$father, $child] = Person::factory()->count(2)->create()->all();

        $head = recAs(test()->secretary)->postJson("/api/v1/family-cards/{$card->id}/members", ['person_id' => $father->id, 'relationship' => 'head', 'sequence' => 1])->assertCreated()->json('data.id');
        recAs(test()->secretary)->postJson("/api/v1/family-cards/{$card->id}/members", ['person_id' => $child->id, 'relationship' => 'head'])->assertUnprocessable()->assertJsonValidationErrors('relationship');
        $childMember = recAs(test()->secretary)->postJson("/api/v1/family-cards/{$card->id}/members", ['person_id' => $child->id, 'relationship' => 'child'])->assertCreated()->json('data.id');

        recAs(test()->head)->getJson("/api/v1/family-cards/{$card->id}")->assertJsonCount(2, 'data.members')->assertJsonPath('data.head_person_id', $father->id);
        recAs(test()->secretary)->patchJson("/api/v1/family-card-members/{$childMember}", ['sequence' => 2])->assertOk()->assertJsonPath('data.sequence', 2);

        recAs(test()->secretary)->postJson("/api/v1/family-card-members/{$childMember}/end", ['left_on' => '2027-08-01', 'leave_reason' => 'moved'])
            ->assertOk()->assertJsonPath('data.leave_reason', 'moved');
        recAs(test()->head)->getJson("/api/v1/family-cards/{$card->id}/members")->assertJsonCount(1, 'data');
        recAs(test()->head)->getJson("/api/v1/family-cards/{$card->id}/members?history=1")->assertJsonCount(2, 'data');
        expect($head)->not->toBeNull();
    });

    it('moves a member to another card', function () {
        [$old, $new] = FamilyCard::factory()->count(2)->create()->all();
        $bride = Person::factory()->create();
        $member = FamilyCardMember::factory()->create(['family_card_id' => $old->id, 'person_id' => $bride->id, 'joined_on' => '2000-01-01']);

        recAs(test()->secretary)->postJson("/api/v1/family-card-members/{$member->id}/move", ['family_card_id' => $new->id, 'date' => '2027-05-01', 'reason' => 'marriage', 'relationship' => 'wife'])
            ->assertCreated()->assertJsonPath('data.family_card_id', $new->id)->assertJsonPath('data.relationship', 'wife');
    });

    it('moves a whole family and reports who was skipped', function () {
        $unit = HouseholdUnit::factory()->create();
        $card = FamilyCard::factory()->create();
        $resident = Resident::factory()->create(['household_unit_id' => $unit->id]);
        Mutation::factory()->create(['resident_id' => $resident->id, 'type' => 'initial', 'occurred_on' => '2027-01-01', 'to_household_unit_id' => $unit->id]);
        FamilyCardMember::factory()->create(['family_card_id' => $card->id, 'person_id' => $resident->person_id]);
        FamilyCardMember::factory()->create(['family_card_id' => $card->id]); // not a resident

        $response = recAs(test()->secretary)->postJson("/api/v1/family-cards/{$card->id}/move", ['type' => 'move_out', 'occurred_on' => '2027-09-01'])->assertCreated();

        expect($response->json('data'))->toHaveCount(1)->and($response->json('skipped'))->toHaveCount(1)->and($resident->fresh()->status->value)->toBe('moved_out');
    });
});

describe('residents and mutations', function () {
    it('registers a resident with a first mutation and lists them with filters', function () {
        $unit = HouseholdUnit::factory()->create();
        $person = Person::factory()->create(['birth_date' => '1990-05-17']);

        $id = recAs(test()->secretary)->postJson('/api/v1/residents', [
            'person_id' => $person->id,
            'resident' => ['legal_address' => 'in_rt', 'living_arrangement' => 'own_home'],
            'mutation' => ['type' => 'move_in', 'occurred_on' => '2027-09-01', 'to_household_unit_id' => $unit->id],
        ])->assertCreated()->assertJsonPath('data.household_unit_id', $unit->id)->assertJsonPath('data.status', 'active')->json('data.id');

        Resident::factory()->create(['person_id' => Person::factory()->create(['birth_date' => '2020-01-01'])->id]);

        recAs(test()->head)->getJson('/api/v1/residents')->assertJsonCount(2, 'data');
        recAs(test()->head)->getJson('/api/v1/residents?age_min=18')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
        recAs(test()->head)->getJson('/api/v1/residents?age_max=10')->assertJsonCount(1, 'data');
        recAs(test()->head)->getJson("/api/v1/residents?household_unit_id={$unit->id}&status=active")->assertJsonCount(1, 'data');
        recAs(test()->head)->getJson('/api/v1/residents?status=deceased')->assertJsonCount(0, 'data');
    });

    it('cannot change status or house through an update', function () {
        $unit = HouseholdUnit::factory()->create();
        $resident = Resident::factory()->create(['household_unit_id' => $unit->id]);

        recAs(test()->secretary)->patchJson("/api/v1/residents/{$resident->id}", ['status' => 'deceased', 'household_unit_id' => null, 'phone' => '0812'])
            ->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.household_unit_id', $unit->id)->assertJsonPath('data.phone', '0812');
    });

    it('records, lists, rejects impossible and voids mutations', function () {
        $unit = HouseholdUnit::factory()->create();
        $other = HouseholdUnit::factory()->create();
        $resident = Resident::factory()->create(['household_unit_id' => $unit->id]);
        Mutation::factory()->create(['resident_id' => $resident->id, 'type' => 'initial', 'occurred_on' => '2027-01-01', 'to_household_unit_id' => $unit->id]);

        $moveId = recAs(test()->secretary)->postJson('/api/v1/mutations', ['resident_id' => $resident->id, 'type' => 'move_within', 'occurred_on' => '2027-06-01', 'to_household_unit_id' => $other->id])
            ->assertCreated()->assertJsonPath('data.from_household_unit_id', $unit->id)->json('data.id');
        recAs(test()->secretary)->postJson('/api/v1/mutations', ['resident_id' => $resident->id, 'type' => 'death', 'occurred_on' => '2027-09-16'])->assertUnprocessable();
        recAs(test()->secretary)->postJson('/api/v1/mutations', ['type' => 'death', 'occurred_on' => '2027-06-02'])->assertUnprocessable()->assertJsonValidationErrors('resident_id');

        recAs(test()->head)->getJson("/api/v1/mutations?resident_id={$resident->id}")->assertJsonCount(2, 'data');
        recAs(test()->secretary)->postJson("/api/v1/mutations/{$moveId}/void", ['reason' => 'salah input'])->assertForbidden();
        recAs(test()->head)->postJson("/api/v1/mutations/{$moveId}/void", ['reason' => 'salah input'])->assertOk()->assertJsonPath('data.void_reason', 'salah input');

        expect($resident->fresh()->household_unit_id)->toBe($unit->id);
        recAs(test()->head)->getJson("/api/v1/mutations?resident_id={$resident->id}")->assertJsonCount(1, 'data');
        recAs(test()->head)->getJson("/api/v1/mutations?resident_id={$resident->id}&voided=1")->assertJsonCount(2, 'data');
        recAs(test()->head)->getJson('/api/v1/mutations?type=initial&from=2027-01-01&to=2027-01-31')->assertJsonCount(1, 'data');
    });

    it('deletes a resident registered by mistake, with a reason', function () {
        $resident = Resident::factory()->create();

        recAs(test()->head)->deleteJson("/api/v1/residents/{$resident->id}", [])->assertUnprocessable()->assertJsonValidationErrors('reason');
        recAs(test()->secretary)->deleteJson("/api/v1/residents/{$resident->id}", ['reason' => 'salah input'])->assertForbidden();
        recAs(test()->head)->deleteJson("/api/v1/residents/{$resident->id}", ['reason' => 'salah input'])->assertNoContent();
    });
});

describe('settings', function () {
    it('is readable by all and editable by head only; go-live freezes with the first mutation', function () {
        recAs(test()->treasurer)->getJson('/api/v1/settings')->assertOk()->assertJsonPath('data.timezone', 'Asia/Jakarta');
        recAs(test()->secretary)->patchJson('/api/v1/settings', ['rt_number' => '003'])->assertForbidden();
        recAs(test()->head)->patchJson('/api/v1/settings', ['rt_number' => '003', 'village' => 'Sukamaju'])->assertOk()->assertJsonPath('data.rt_number', '003');

        $resident = Resident::factory()->create();
        Mutation::factory()->create(['resident_id' => $resident->id, 'type' => 'initial', 'occurred_on' => '2027-01-01']);
        recAs(test()->head)->patchJson('/api/v1/settings', ['go_live_date' => '2026-01-01'])->assertUnprocessable()->assertJsonValidationErrors('go_live_date');
    });
});

describe('documents', function () {
    it('reviews without writing, applies, and lists the checklist', function () {
        $ktp = ['document_type' => 'ktp', 'issued_on' => '2026-01-10', 'person' => ['fields' => ['nik' => '9901011705900001', 'full_name' => 'BUDI SANTOSO', 'sex' => 'male', 'birth_date' => '1990-05-17']]];

        recAs(test()->secretary)->postJson('/api/v1/documents/review', $ktp)->assertOk()->assertJsonPath('data.subjects.0.match.status', 'new');
        expect(Person::count())->toBe(0);

        $response = recAs(test()->secretary)->postJson('/api/v1/documents/apply', $ktp)->assertCreated();
        expect($response->json('data.persons.0.nik'))->toBe('9901011705900001')->and($response->json('data.document_ids'))->toHaveCount(1);

        recAs(test()->secretary)->postJson('/api/v1/documents/apply', [...$ktp, 'person' => ['fields' => [...$ktp['person']['fields'], 'occupation' => 'GURU']]])->assertCreated();
        expect(Person::count())->toBe(1);
    });

    it('answers 422 with positional error keys when a decision is missing', function () {
        Person::factory()->create(['nik' => '9901011705900001', 'full_name' => 'BUDI SANTOSO', 'occupation' => 'GURU', 'field_sources' => ['occupation' => ['doc' => 'ktp', 'issued_on' => '2026-01-10']]]);

        recAs(test()->secretary)->postJson('/api/v1/documents/apply', ['document_type' => 'ktp', 'issued_on' => '2026-01-10', 'person' => ['fields' => ['nik' => '9901011705900001', 'occupation' => 'PETANI']]])
            ->assertUnprocessable()->assertJsonValidationErrors('person.choices.occupation');
    });

    it('is closed to the treasurer', function () {
        recAs(test()->treasurer)->postJson('/api/v1/documents/apply', [])->assertForbidden();
        recAs(test()->treasurer)->postJson('/api/v1/documents/review', [])->assertForbidden();
    });

    it('reports checklist counts and lists', function () {
        Resident::factory()->create(['person_id' => Person::factory()->create(['birth_date' => '1990-01-01'])->id]);

        recAs(test()->treasurer)->getJson('/api/v1/document-checklist')->assertOk()->assertJsonPath('data.ktp_missing', 1)->assertJsonPath('data.kk_missing', 1);
        recAs(test()->treasurer)->getJson('/api/v1/document-checklist?key=ktp_missing')->assertOk()->assertJsonCount(1, 'data');
        recAs(test()->treasurer)->getJson('/api/v1/document-checklist?key=nope')->assertUnprocessable();
    });
});

it('exposes the whole API in the OpenAPI document', function () {
    Gate::define('viewApiDocs', fn (?User $user = null) => true); // the docs are local-only by default
    $paths = array_keys($this->getJson('/docs/api.json')->assertOk()->json('paths'));

    expect($paths)->toContain('/v1/persons', '/v1/persons/{person}/merge', '/v1/family-cards/{familyCard}/move', '/v1/mutations/{mutation}/void', '/v1/documents/apply', '/v1/documents/review', '/v1/settings', '/v1/residents', '/v1/household-units', '/v1/document-checklist');
});

describe('review fixes', function () {
    it('answers 422, not 500, for malformed mutation list filters', function () {
        $client = recAs($this->head); // one login: the login endpoint is rate limited

        foreach (['resident_id=abc', 'from=yesterday', 'to=2027-13-45', 'type=teleport', 'voided=maybe'] as $bad) {
            $client->getJson("/api/v1/mutations?{$bad}")->assertUnprocessable();
        }
        $client->getJson('/api/v1/mutations?from=2027-01-01&to=2027-12-31&type=death')->assertOk();
    });

    it('refuses to move an ended membership instead of moving the person\'s current one', function () {
        $person = Person::factory()->create();
        $old = FamilyCardMember::factory()->left('2027-03-01', 'moved')->create(['person_id' => $person->id, 'family_card_id' => FamilyCard::factory()->create()->id]);
        $current = FamilyCardMember::factory()->create(['person_id' => $person->id, 'family_card_id' => FamilyCard::factory()->create()->id]);
        $target = FamilyCard::factory()->create();

        $client = recAs($this->head);
        $client->postJson("/api/v1/family-card-members/{$old->id}/move", ['family_card_id' => $target->id, 'date' => '2027-09-01', 'reason' => 'moved'])
            ->assertUnprocessable()->assertJsonValidationErrors('member');

        expect($current->fresh()->left_on)->toBeNull();
    });
});
