<?php

use App\Actions\Mutations\RecordMutation;
use App\Actions\Mutations\VoidMutation;
use App\Actions\Residents\RegisterResident;
use App\Actions\Users\TransferHead;
use App\Models\FamilyCard;
use App\Models\HouseholdUnit;
use App\Models\Person;
use App\Models\Resident;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Activitylog\Models\Activity;

function auditLast(?string $logName = null): Activity
{
    return Activity::query()->when($logName, fn ($q) => $q->where('log_name', $logName))->latest('id')->firstOrFail();
}

describe('model changes', function () {
    it('logs a creation with the new values and without bookkeeping columns', function () {
        $person = Person::factory()->create(['full_name' => 'SITI AMINAH']);

        $log = auditLast('person');

        expect($log->event)->toBe('created')
            ->and($log->subject_type)->toBe(Person::class)
            ->and($log->subject_id)->toBe($person->id) // a UUID, not a bigint
            ->and($log->subject->is($person))->toBeTrue()
            ->and($log->attribute_changes['attributes']['full_name'])->toBe('SITI AMINAH')
            ->and($log->attribute_changes['attributes'])->not->toHaveKeys(['version', 'sync_revision', 'updated_at']);
    });

    it('logs an update with only what changed, old and new', function () {
        $person = Person::factory()->create(['occupation' => 'PETANI']);

        $person->update(['occupation' => 'GURU']);

        $log = auditLast('person');
        expect($log->event)->toBe('updated')
            ->and($log->attribute_changes['attributes'])->toBe(['occupation' => 'GURU'])
            ->and($log->attribute_changes['old'])->toBe(['occupation' => 'PETANI']);
    });

    it('logs enum and date changes as plain values', function () {
        $person = Person::factory()->create(['birth_date' => '1990-05-17', 'sex' => 'male']);

        $person->update(['sex' => 'female', 'birth_date' => '1990-05-18']);

        $changes = auditLast('person')->attribute_changes;
        expect($changes['attributes']['sex'])->toBe('female')
            ->and($changes['old']['sex'])->toBe('male')
            ->and($changes['attributes']['birth_date'])->toBe('1990-05-18');
    });

    it('logs a soft delete and a restore', function () {
        $person = Person::factory()->create();

        $person->delete();
        expect(auditLast('person')->event)->toBe('deleted');

        $person->restore();
        expect(auditLast('person')->event)->toBe('restored');
    });

    it('does not log a write that changed nothing', function () {
        $person = Person::factory()->create();
        $count = Activity::count();

        $person->update(['full_name' => $person->full_name]);

        expect(Activity::count())->toBe($count);
    });

    it('records who did it', function () {
        $user = User::factory()->create();
        $this->actingAs($user);

        $person = Person::factory()->create();

        expect(auditLast('person')->causer->is($user))->toBeTrue()
            ->and($person->exists)->toBeTrue();
    });

    it('marks changes made outside a request as coming from the console', function () {
        Person::factory()->create();

        expect(auditLast('person')->properties['via'])->toBe('console');
    });
});

describe('secrets', function () {
    it('never writes a password or token to the log, and logs no empty password update', function () {
        $user = User::factory()->create(['password' => 'rahasia-sekali']);
        $count = Activity::count();

        $user->forceFill(['password' => 'rahasia-baru', 'remember_token' => 'abc', 'last_login_at' => now()])->save();

        expect(Activity::count())->toBe($count);
        expect(json_encode(Activity::all()->map->only(['attribute_changes', 'properties'])))
            ->not->toContain('rahasia')->not->toContain('$2y$');
    });

    it('audits role and activation changes of users, with the user id as subject', function () {
        $user = User::factory()->create();

        $user->update(['role' => 'treasurer', 'is_active' => false]);

        $log = auditLast('user');
        expect($log->subject_id)->toBe((string) $user->id)
            ->and($log->attribute_changes['attributes'])->toBe(['role' => 'treasurer', 'is_active' => false])
            ->and($log->attribute_changes['old'])->toBe(['role' => 'secretary', 'is_active' => true]);
        // Looking the history up from the user works with the string subject column.
        expect($user->activitiesAsSubject()->count())->toBe(2);
    });
});

describe('population changes', function () {
    it('leaves a trail for a registration, a move-out and a void', function () {
        $this->travelTo(Carbon::parse('2027-09-15 10:00', 'Asia/Jakarta'));
        Setting::current()->update(['go_live_date' => '2027-01-01']);
        $actor = User::factory()->create();
        $this->actingAs($actor);

        $resident = (new RegisterResident)->execute(
            Person::factory()->create(),
            ['legal_address' => 'in_rt', 'living_arrangement' => 'own_home'],
            ['type' => 'initial', 'occurred_on' => '2027-01-01', 'to_household_unit_id' => HouseholdUnit::factory()->create()->id],
            $actor,
        );
        $out = (new RecordMutation)->execute($resident, ['type' => 'move_out', 'occurred_on' => '2027-03-01'], $actor);
        (new VoidMutation)->execute($out, 'Salah catat', $actor);

        $mutationLogs = Activity::where('log_name', 'mutation')->orderBy('id')->get();
        expect($mutationLogs->pluck('event')->all())->toBe(['created', 'created', 'updated'])
            ->and($mutationLogs->last()->attribute_changes['attributes']['void_reason'])->toBe('Salah catat')
            ->and($mutationLogs->last()->causer->is($actor))->toBeTrue();

        // The derived status changes are audited on the resident too: active -> moved_out -> active.
        $statuses = Activity::where('log_name', 'resident')->where('event', 'updated')->orderBy('id')->get()
            ->map(fn (Activity $a) => $a->attribute_changes['attributes']['status'] ?? null)->filter()->values()->all();
        expect($statuses)->toBe(['moved_out', 'active']);
    });
});

describe('explicit events', function () {
    it('logs a login with the device, as the user who logged in', function () {
        $user = User::factory()->create(['username' => 'siti']);

        $token = apiToken($user, 'Redmi Note 12');

        $log = Activity::where('event', 'login')->firstOrFail();
        expect($log->causer->is($user))->toBeTrue()
            ->and($log->properties['via'])->toBe('device')
            ->and($log->properties['device_name'])->toBe('Redmi Note 12')
            ->and($log->properties['device_token_id'])->toBe(PersonalAccessToken::findToken($token)->id);
    });

    it('stamps changes made through the API with the device that made them', function () {
        $head = User::factory()->head()->create();
        $secretary = User::factory()->create();
        $token = apiToken($head, 'HP Ketua');

        api($token)->patchJson("/api/v1/users/{$secretary->id}", ['name' => 'Nama Baru'])->assertOk();

        $log = auditLast('user');
        expect($log->causer->is($head))->toBeTrue()
            ->and($log->properties['via'])->toBe('device')
            ->and($log->properties['device_name'])->toBe('HP Ketua')
            ->and($log->attribute_changes['attributes'])->toBe(['name' => 'Nama Baru']);
    });

    it('logs password changes, resets, logouts, device revocations and head transfers', function () {
        $head = User::factory()->head()->create();
        $secretary = User::factory()->secretary()->create();
        $headToken = apiToken($head, 'HP Ketua');
        apiToken($secretary, 'HP Sekretaris');
        $deviceId = PersonalAccessToken::where('name', 'HP Sekretaris')->value('id');

        api($headToken)->deleteJson("/api/v1/devices/{$deviceId}")->assertNoContent();
        api($headToken)->postJson("/api/v1/users/{$secretary->id}/reset-password")->assertOk();
        api($headToken)->postJson('/api/v1/auth/change-password', ['current_password' => 'password', 'password' => 'kata-sandi-baru'])->assertNoContent();
        (new TransferHead)->execute($secretary->fresh());
        api($headToken)->postJson('/api/v1/auth/logout')->assertNoContent();

        $events = Activity::where('log_name', 'audit')->pluck('event')->all();
        expect($events)->toContain('device_revoked', 'password_reset', 'password_changed', 'head_transferred', 'logout');

        $transfer = Activity::where('event', 'head_transferred')->firstOrFail();
        expect($transfer->properties['previous_head_id'])->toBe($head->id);
        // The temporary password never reaches the log.
        expect(json_encode(Activity::where('event', 'password_reset')->get()->map->properties))->not->toContain('temporary');
    });
});

it('does not log phantom changes for columns that have database defaults', function () {
    // Created without those columns, then changed once: only the real change may be logged.
    $card = FamilyCard::query()->create(['head_name' => 'BUDI', 'address' => 'GG. MAWAR']);
    $resident = Resident::query()->create(['person_id' => Person::factory()->create()->id, 'legal_address' => 'in_rt', 'living_arrangement' => 'own_home']);
    $person = Person::query()->create(['full_name' => 'SITI', 'sex' => 'female']);
    $user = User::query()->create(['name' => 'X', 'username' => 'x.user', 'password' => 'rahasia123', 'role' => 'secretary']);

    $card->update(['address' => 'GG. MELATI']);
    $resident->update(['phone' => '0812']);
    $person->update(['occupation' => 'GURU']);
    $user->update(['name' => 'Y']);

    foreach (['family_card' => 'address', 'resident' => 'phone', 'person' => 'occupation', 'user' => 'name'] as $log => $column) {
        $update = Activity::where('log_name', $log)->where('event', 'updated')->latest('id')->firstOrFail();

        expect(array_keys($update->attribute_changes['attributes']))->toBe([$column], "{$log} update");
    }
});
