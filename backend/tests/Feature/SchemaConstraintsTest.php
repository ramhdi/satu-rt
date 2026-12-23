<?php

use App\Models\FamilyCard;
use App\Models\FamilyCardMember;
use App\Models\HouseholdUnit;
use App\Models\Mutation;
use App\Models\Person;
use App\Models\PersonDocument;
use App\Models\Resident;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Run a statement that the database must reject. A failed statement aborts a Postgres
 * transaction, so it runs in a savepoint (nested transaction) to keep the test usable.
 */
function rejected(Closure $statement): void
{
    try {
        DB::transaction($statement);
    } catch (QueryException) {
        expect(true)->toBeTrue(); // counts as the assertion

        return;
    }

    throw new RuntimeException('Expected the database to reject this statement, but it was accepted.');
}

/** Raw column update that bypasses the Eloquent enum casts, to exercise the CHECK constraints. */
function rejectedRawValue(string $table, string $id, string $column, string $value): void
{
    rejected(fn () => DB::table($table)->where('id', $id)->update([$column => $value]));
}

it('attaches the sync trigger to every syncable table and to no other', function () {
    $triggered = DB::table('pg_trigger')
        ->join('pg_class', 'pg_class.oid', '=', 'pg_trigger.tgrelid')
        ->where('pg_trigger.tgname', 'like', '%_sync_stamp')
        ->pluck('pg_class.relname')->sort()->values()->all();

    expect($triggered)->toBe([
        'family_card_members', 'family_cards', 'household_units', 'mutations',
        'person_documents', 'persons', 'residents',
    ]);
});

describe('persons', function () {
    it('allows a person without NIK, even several', function () {
        Person::factory()->withoutNik()->count(2)->create();

        expect(Person::count())->toBe(2);
    });

    it('rejects a NIK that is not exactly 16 digits', function (string $nik) {
        rejected(fn () => Person::factory()->create(['nik' => $nik]));
    })->with(['too short' => '123456789012345', 'letters' => '99010117059000AB', 'padded' => '99010117059000 ']);

    it('rejects a duplicate NIK but frees it after a soft delete', function () {
        $first = Person::factory()->create();

        rejected(fn () => Person::factory()->create(['nik' => $first->nik]));

        $first->delete();
        $second = Person::factory()->create(['nik' => $first->nik]);

        expect($second->nik)->toBe($first->nik);
    });

    it('defaults field_sources to an empty object and nationality to WNI', function () {
        $id = DB::table('persons')->insertGetId(['id' => (string) Str::uuid7(), 'full_name' => 'X', 'sex' => 'male'], 'id');
        $row = DB::table('persons')->find($id);

        expect($row->field_sources)->toBe('{}')->and($row->nationality)->toBe('wni');
    });
});

describe('family cards', function () {
    it('rejects a duplicate or malformed card number, allows several without one', function () {
        $card = FamilyCard::factory()->create();

        rejected(fn () => FamilyCard::factory()->create(['family_card_number' => $card->family_card_number]));
        rejected(fn () => FamilyCard::factory()->create(['family_card_number' => '123']));

        FamilyCard::factory()->count(2)->create(['family_card_number' => null]);
        expect(FamilyCard::whereNull('family_card_number')->count())->toBe(2);
    });
});

describe('family card members', function () {
    it('allows one open membership per person only', function () {
        $person = Person::factory()->create();
        FamilyCardMember::factory()->create(['person_id' => $person->id]);

        rejected(fn () => FamilyCardMember::factory()->create(['person_id' => $person->id]));
    });

    it('allows a new membership after the previous one is closed', function () {
        $person = Person::factory()->create();
        FamilyCardMember::factory()->left('2024-01-01', 'marriage')->create(['person_id' => $person->id]);
        FamilyCardMember::factory()->create(['person_id' => $person->id]);

        expect($person->memberships()->count())->toBe(2)
            ->and($person->currentMembership)->not->toBeNull();
    });

    it('rejects an unknown leave reason, a reason without a leave date and a leave before the join', function () {
        $closed = FamilyCardMember::factory()->left('2024-01-01', 'death')->create();
        rejectedRawValue('family_card_members', $closed->id, 'leave_reason', 'vacation');
        rejected(fn () => FamilyCardMember::factory()->create(['leave_reason' => 'death']));
        rejected(fn () => FamilyCardMember::factory()->create(['joined_on' => '2024-05-01', 'left_on' => '2024-04-01']));
    });

    it('accepts a relationship value outside today\'s list (government code table, no CHECK)', function () {
        $member = FamilyCardMember::factory()->create();
        DB::table('family_card_members')->where('id', $member->id)->update(['relationship' => 'some_future_value']);

        expect(DB::table('family_card_members')->where('id', $member->id)->value('relationship'))->toBe('some_future_value');
    });
});

describe('person documents', function () {
    it('rejects an unknown type and a KK without a card', function () {
        rejectedRawValue('person_documents', PersonDocument::factory()->create()->id, 'document_type', 'sim');
        rejected(fn () => PersonDocument::factory()->create(['document_type' => 'kk', 'family_card_id' => null]));

        $card = FamilyCard::factory()->create();
        expect(PersonDocument::factory()->create(['document_type' => 'kk', 'family_card_id' => $card->id])->exists)->toBeTrue();
    });
});

describe('residents', function () {
    it('allows only one live resident row per person', function () {
        $person = Person::factory()->create();
        $resident = Resident::factory()->create(['person_id' => $person->id]);

        rejected(fn () => Resident::factory()->create(['person_id' => $person->id]));

        $resident->delete();
        expect(Resident::factory()->create(['person_id' => $person->id])->exists)->toBeTrue();
    });

    it('rejects values outside the RT-internal lists', function (string $column, string $value) {
        rejectedRawValue('residents', Resident::factory()->create()->id, $column, $value);
    })->with([
        ['legal_address', 'abroad'],
        ['living_arrangement', 'tent'],
        ['stay_reason', 'holiday'],
        ['status', 'gone'],
    ]);

    it('requires lives_here when the legal address is elsewhere', function () {
        rejected(fn () => Resident::factory()->elsewhere()->away()->create());

        expect(Resident::factory()->elsewhere()->create()->lives_here)->toBeTrue()
            ->and(Resident::factory()->away()->create()->lives_here)->toBeFalse();
    });
});

describe('mutations', function () {
    it('rejects an unknown type', function () {
        rejectedRawValue('mutations', Mutation::factory()->create()->id, 'type', 'teleport');
    });

    it('requires voided_at and voided_by together, and a reason only on a voided row', function () {
        $user = User::factory()->create();

        rejected(fn () => Mutation::factory()->create(['voided_at' => now()]));
        rejected(fn () => Mutation::factory()->create(['voided_by' => $user->id]));
        rejected(fn () => Mutation::factory()->create(['void_reason' => 'oops']));

        $voided = Mutation::factory()->create(['voided_at' => now(), 'voided_by' => $user->id, 'void_reason' => 'oops']);
        expect($voided->isVoided())->toBeTrue();
    });

    it('requires an existing recorder', function () {
        rejected(fn () => Mutation::factory()->create(['recorded_by' => 999999]));
    });
});

describe('household units', function () {
    it('allows duplicates (warned by the Action, not blocked)', function () {
        HouseholdUnit::factory()->count(2)->create(['address' => 'GG. MAWAR', 'label' => null]);

        expect(HouseholdUnit::count())->toBe(2);
    });

    it('requires latitude and longitude together and within range', function () {
        rejected(fn () => HouseholdUnit::factory()->create(['latitude' => -6.2]));
        rejected(fn () => HouseholdUnit::factory()->create(['latitude' => 91, 'longitude' => 106.8]));

        expect(HouseholdUnit::factory()->create(['latitude' => -6.2, 'longitude' => 106.8])->exists)->toBeTrue();
    });
});

describe('settings', function () {
    it('is a singleton', function () {
        expect(Setting::current()->id)->toBe(1)
            ->and(Setting::current()->timezone)->toBe('Asia/Jakarta');

        rejected(fn () => Setting::query()->create(['id' => 2]));
    });
});
