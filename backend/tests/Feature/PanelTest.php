<?php

use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\ChangePassword;
use App\Filament\Pages\SettingsPage;
use App\Filament\Resources\FamilyCards\Pages\EditFamilyCard;
use App\Filament\Resources\FamilyCards\RelationManagers\MembersRelationManager;
use App\Filament\Resources\HouseholdUnits\Pages\CreateHouseholdUnit;
use App\Filament\Resources\HouseholdUnits\Pages\ListHouseholdUnits;
use App\Filament\Resources\Mutations\Pages\ListMutations;
use App\Filament\Resources\Persons\Pages\CreatePerson;
use App\Filament\Resources\Persons\Pages\EditPerson;
use App\Filament\Resources\Residents\Pages\CreateResident;
use App\Filament\Resources\Residents\Pages\EditResident;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Widgets\RtOverview;
use App\Models\FamilyCard;
use App\Models\FamilyCardMember;
use App\Models\HouseholdUnit;
use App\Models\Mutation;
use App\Models\Person;
use App\Models\Resident;
use App\Models\Setting;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-09-15 10:00', 'Asia/Jakarta'));
    Setting::current()->update(['go_live_date' => '2027-01-01']);
});

function panelAs(User $user): void
{
    test()->actingAs($user);
}

describe('signing in', function () {
    it('signs in with a username, in any letter case', function () {
        User::factory()->head()->create(['username' => 'ketua']);

        Livewire::test(Login::class)->fillForm(['username' => ' Ketua ', 'password' => 'password'])->call('authenticate')->assertHasNoFormErrors();

        expect(auth()->check())->toBeTrue()->and(auth()->user()->username)->toBe('ketua');
    });

    it('refuses a wrong password, an unknown user and a deactivated user with one message', function () {
        User::factory()->head()->create(['username' => 'ketua']);
        User::factory()->inactive()->create(['username' => 'lama']);

        foreach ([['ketua', 'salah'], ['tidakada', 'password'], ['lama', 'password']] as [$username, $password]) {
            Livewire::test(Login::class)->fillForm(['username' => $username, 'password' => $password])->call('authenticate')->assertHasFormErrors(['username']);
        }
        expect(auth()->check())->toBeFalse();
    });

    it('keeps a user with a temporary password on the change-password page until it is changed', function () {
        $user = User::factory()->secretary()->create(['must_change_password' => true]);
        panelAs($user);

        $this->get('/admin')->assertRedirect('/admin/ganti-kata-sandi');
        $this->get('/admin/persons')->assertRedirect('/admin/ganti-kata-sandi');
        $this->get('/admin/ganti-kata-sandi')->assertOk();

        Livewire::test(ChangePassword::class)
            ->fillForm(['current_password' => 'password', 'password' => 'kata-sandi-baru', 'password_confirmation' => 'kata-sandi-baru'])
            ->call('save')->assertHasNoFormErrors();

        expect($user->fresh()->must_change_password)->toBeFalse();
        $this->get('/admin')->assertOk();
    });

    it('rejects a wrong current password', function () {
        panelAs(User::factory()->secretary()->create(['must_change_password' => true]));

        Livewire::test(ChangePassword::class)
            ->fillForm(['current_password' => 'salah', 'password' => 'kata-sandi-baru', 'password_confirmation' => 'kata-sandi-baru'])
            ->call('save');

        expect(auth()->user()->must_change_password)->toBeTrue();
    });
});

describe('access by role', function () {
    it('opens every list for the head', function () {
        panelAs(User::factory()->head()->create());

        foreach (['', '/household-units', '/persons', '/family-cards', '/residents', '/mutations', '/users', '/activity-logs', '/pengaturan'] as $path) {
            $this->get("/admin{$path}")->assertOk();
        }
    });

    it('hides accounts and the audit log from the treasurer, who can still read records', function () {
        panelAs(User::factory()->treasurer()->create());

        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/activity-logs')->assertForbidden();
        $this->get('/admin/persons')->assertOk();
        $this->get('/admin/persons/create')->assertForbidden();
        $this->get('/admin/pengaturan')->assertOk();
    });

    it('lets the secretary enter data but not manage accounts or void', function () {
        panelAs(User::factory()->secretary()->create());

        $this->get('/admin/persons/create')->assertOk();
        $this->get('/admin/users')->assertForbidden();
    });
});

describe('household units', function () {
    it('creates one through the Action and warns about a twin', function () {
        panelAs(User::factory()->secretary()->create());
        HouseholdUnit::factory()->create(['address' => 'Gg. Mawar 3', 'label' => 'Rumah Hijau']);

        Livewire::test(CreateHouseholdUnit::class)->fillForm(['address' => 'GG. MAWAR 3', 'label' => 'rumah hijau'])->call('create')->assertHasNoFormErrors()
            ->assertNotified('Sudah ada rumah dengan alamat dan label yang sama.');

        expect(HouseholdUnit::count())->toBe(2);
    });

    it('refuses to delete an occupied unit, with a message', function () {
        panelAs(User::factory()->head()->create());
        $unit = HouseholdUnit::factory()->create();
        Resident::factory()->create(['household_unit_id' => $unit->id]);

        Livewire::test(ListHouseholdUnits::class)->callAction(TestAction::make('delete')->table($unit))->assertNotified('Tidak dapat disimpan');

        expect(HouseholdUnit::find($unit->id))->not->toBeNull();
    });
});

describe('persons', function () {
    it('creates a person and blocks a duplicate NIK with a message instead of a crash', function () {
        panelAs(User::factory()->secretary()->create());
        $data = ['full_name' => 'BUDI SANTOSO', 'sex' => 'male', 'nik' => '9901011705900001', 'birth_date' => '1990-05-17'];

        Livewire::test(CreatePerson::class)->fillForm($data)->call('create')->assertHasNoFormErrors();
        expect(Person::count())->toBe(1);

        Livewire::test(CreatePerson::class)->fillForm([...$data, 'full_name' => 'LAIN'])->call('create')->assertNotified('Data sudah ada');
        expect(Person::count())->toBe(1);
    });

    it('merges a duplicate from the edit page, for the head only', function () {
        $keep = Person::factory()->withoutNik()->create();
        $dup = Person::factory()->create(['nik' => '9901015705900002']);

        panelAs(User::factory()->secretary()->create());
        Livewire::test(EditPerson::class, ['record' => $keep->getKey()])->assertActionHidden('merge');

        panelAs(User::factory()->head()->create());
        Livewire::test(EditPerson::class, ['record' => $keep->getKey()])
            ->callAction('merge', ['duplicate_id' => $dup->id, 'take' => ['nik']])->assertNotified('Data digabungkan');

        expect($keep->fresh()->nik)->toBe('9901015705900002')->and(Person::find($dup->id))->toBeNull();
    });
});

describe('residents and mutations', function () {
    it('registers a resident with the first mutation', function () {
        panelAs(User::factory()->secretary()->create());
        $person = Person::factory()->create();
        $unit = HouseholdUnit::factory()->create();

        Livewire::test(CreateResident::class)->fillForm([
            'person_id' => $person->id, 'legal_address' => 'in_rt', 'living_arrangement' => 'own_home',
            'mutation_type' => 'move_in', 'mutation_date' => '2027-09-01', 'mutation_unit' => $unit->id,
        ])->call('create')->assertHasNoFormErrors();

        $resident = Resident::where('person_id', $person->id)->firstOrFail();
        expect($resident->household_unit_id)->toBe($unit->id)->and(Mutation::count())->toBe(1);
    });

    it('records a mutation from the resident page and shows impossible ones as a message', function () {
        panelAs(User::factory()->secretary()->create());
        $unit = HouseholdUnit::factory()->create();
        $resident = Resident::factory()->create(['household_unit_id' => $unit->id]);
        Mutation::factory()->create(['resident_id' => $resident->id, 'type' => 'initial', 'occurred_on' => '2027-01-01', 'to_household_unit_id' => $unit->id]);

        Livewire::test(EditResident::class, ['record' => $resident->getKey()])
            ->callAction('mutation', ['type' => 'death', 'occurred_on' => '2027-08-01'])->assertNotified('Mutasi dicatat');
        expect($resident->fresh()->status->value)->toBe('deceased');

        Livewire::test(EditResident::class, ['record' => $resident->getKey()])
            ->callAction('mutation', ['type' => 'move_out', 'occurred_on' => '2027-08-02'])->assertNotified('Tidak dapat disimpan');
    });

    it('does not let the edit form change status or house', function () {
        panelAs(User::factory()->secretary()->create());
        $unit = HouseholdUnit::factory()->create();
        $resident = Resident::factory()->create(['household_unit_id' => $unit->id]);

        Livewire::test(EditResident::class, ['record' => $resident->getKey()])->fillForm(['phone' => '0812'])->call('save')->assertHasNoFormErrors();

        expect($resident->fresh()->phone)->toBe('0812')->and($resident->fresh()->status->value)->toBe('active')->and($resident->fresh()->household_unit_id)->toBe($unit->id);
    });

    it('voids a mutation as head, not as secretary', function () {
        $unit = HouseholdUnit::factory()->create();
        $other = HouseholdUnit::factory()->create();
        $resident = Resident::factory()->create(['household_unit_id' => $other->id]);
        Mutation::factory()->create(['resident_id' => $resident->id, 'type' => 'initial', 'occurred_on' => '2027-01-01', 'to_household_unit_id' => $unit->id]);
        $move = Mutation::factory()->create(['resident_id' => $resident->id, 'type' => 'move_within', 'occurred_on' => '2027-06-01', 'from_household_unit_id' => $unit->id, 'to_household_unit_id' => $other->id]);

        panelAs(User::factory()->secretary()->create());
        Livewire::test(ListMutations::class)->assertActionHidden(TestAction::make('void')->table($move));

        panelAs(User::factory()->head()->create());
        Livewire::test(ListMutations::class)->callAction(TestAction::make('void')->table($move), ['reason' => 'salah input'])->assertNotified('Mutasi dibatalkan');

        expect($move->fresh()->isVoided())->toBeTrue();
    });
});

describe('family cards', function () {
    it('adds and ends members from the card page', function () {
        panelAs(User::factory()->secretary()->create());
        $card = FamilyCard::factory()->create();
        $person = Person::factory()->create();

        $component = Livewire::test(MembersRelationManager::class, ['ownerRecord' => $card, 'pageClass' => EditFamilyCard::class]);
        $component->callAction(TestAction::make('add')->table(), ['person_id' => $person->id, 'relationship' => 'head', 'sequence' => 1])->assertNotified('Anggota ditambahkan');
        expect($card->fresh()->head_person_id)->toBe($person->id);

        $member = FamilyCardMember::where('person_id', $person->id)->firstOrFail();
        $component->callAction(TestAction::make('end')->table($member), ['left_on' => '2027-08-01', 'leave_reason' => 'moved']);
        expect($member->fresh()->left_on?->toDateString())->toBe('2027-08-01')->and($card->fresh()->head_person_id)->toBeNull();
    });
});

describe('accounts and settings', function () {
    it('lets the head create a secretary but not a head or superuser', function () {
        panelAs(User::factory()->head()->create());
        $base = ['name' => 'Sekretaris Baru', 'username' => 'sekretaris2', 'password' => 'sementara123'];

        Livewire::test(CreateUser::class)->fillForm([...$base, 'role' => 'secretary'])->call('create')->assertHasNoFormErrors();
        $created = User::where('username', 'sekretaris2')->firstOrFail();
        expect($created->must_change_password)->toBeTrue()->and($created->role->value)->toBe('secretary');

        Livewire::test(CreateUser::class)->fillForm([...$base, 'username' => 'penyusup', 'role' => 'superuser'])->call('create');
        expect(User::where('username', 'penyusup')->exists())->toBeFalse();
    });

    it('deactivates and resets a password from the list', function () {
        panelAs(User::factory()->head()->create());
        $secretary = User::factory()->secretary()->create();

        Livewire::test(ListUsers::class)->callAction(TestAction::make('reset')->table($secretary))->assertNotified('Kata sandi sementara');
        expect($secretary->fresh()->must_change_password)->toBeTrue();

        Livewire::test(ListUsers::class)->callAction(TestAction::make('deactivate')->table($secretary));
        expect($secretary->fresh()->is_active)->toBeFalse();
    });

    it('saves the RT identity as head and shows it read-only to others', function () {
        panelAs(User::factory()->head()->create());
        Livewire::test(SettingsPage::class)->fillForm(['rt_number' => '003', 'village' => 'Sukamaju'])->call('save')->assertNotified('Pengaturan disimpan');
        expect(Setting::current()->rt_number)->toBe('003');

        panelAs(User::factory()->treasurer()->create());
        Livewire::test(SettingsPage::class)->call('save')->assertForbidden();
    });
});

it('shows the overview numbers on the home page', function () {
    panelAs(User::factory()->head()->create());
    Resident::factory()->create();

    $this->get('/admin')->assertOk();
    Livewire::test(RtOverview::class)->assertSee('Warga aktif')->assertSee('KK belum ada');
});
