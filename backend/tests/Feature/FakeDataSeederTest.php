<?php

use App\Models\FamilyCard;
use App\Models\HouseholdUnit;
use App\Models\Mutation;
use App\Models\Person;
use App\Models\Resident;
use App\Models\Setting;
use App\Models\User;
use App\Support\Ledger\MutationLedger;
use App\Support\Reports\Dashboard;
use App\Support\Reports\PopulationMovement;
use Database\Seeders\FakeDataSeeder;
use Illuminate\Support\Carbon;

// One run of the seeder takes about 25 s: this file runs it once.
it('seeds a believable RT that obeys the ledger and agrees with the reports', function () {
    User::factory()->head()->create(['username' => 'ketua']); // the seeder records its mutations as this user
    (new FakeDataSeeder)->run();

    $active = Resident::query()->where('status', 'active')->count();
    $dashboard = (new Dashboard)->compute();
    $r2 = (new PopulationMovement)->forMonth(Carbon::today());

    expect(Person::query()->count())->toBeBetween(290, 340)
        ->and($active)->toBeBetween(260, 310)
        ->and(HouseholdUnit::query()->count())->toBe(80)
        ->and(Setting::current()->go_live_date->lt(Carbon::today()->subYears(2)))->toBeTrue()
        ->and(Mutation::query()->whereIn('type', ['birth', 'death', 'move_in', 'move_out', 'move_within'])->distinct()->pluck('type'))->toHaveCount(5)
        ->and($dashboard['residents']['active'])->toBe($active)
        ->and($r2['all']['ending']['total'])->toBe($active)
        ->and($dashboard['residents']['not_living_here'])->toBeGreaterThan(0)
        ->and($dashboard['by_legal_address']['elsewhere'])->toBeGreaterThan(0)
        ->and($dashboard['documents_to_chase']['kk_missing'] + $dashboard['documents_to_chase']['ktp_missing'] + $dashboard['documents_to_chase']['kia_missing'])->toBeGreaterThan(0)
        ->and($dashboard['documents_to_chase']['turning_17'])->toBeGreaterThan(0)
        ->and(FamilyCard::query()->where('is_partial', true)->count())->toBeGreaterThan(0);

    // Every resident's stored status and house equal what the ledger says.
    foreach (Resident::query()->get() as $resident) {
        $state = MutationLedger::replay($resident->mutations()->whereNull('voided_at')->get())['state'];
        expect($resident->status)->toBe($state->status, "status of {$resident->id}")
            ->and($resident->household_unit_id)->toBe($state->householdUnitId, "house of {$resident->id}");
    }

    // Seeding again adds nothing instead of failing on duplicate numbers.
    $people = Person::query()->count();
    (new FakeDataSeeder)->run();
    expect(Person::query()->count())->toBe($people);

    // Fake NIKs use the non-existent province code 99: nothing here can be a real person's number.
    expect(Person::query()->whereNotNull('nik')->where('nik', 'not like', '99%')->count())->toBe(0);
});
