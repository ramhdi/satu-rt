<?php

namespace Database\Seeders;

use App\Actions\FamilyCards\AddFamilyCardMember;
use App\Actions\FamilyCards\EndFamilyCardMembership;
use App\Actions\FamilyCards\SaveFamilyCard;
use App\Actions\Mutations\MoveFamily;
use App\Actions\Mutations\RecordMutation;
use App\Actions\Persons\SavePerson;
use App\Actions\Residents\RegisterResident;
use App\Actions\Settings\UpdateSettings;
use App\Actions\Units\SaveHouseholdUnit;
use App\Enums\ResidentStatus;
use App\Enums\Sex;
use App\Models\FamilyCard;
use App\Models\HouseholdUnit;
use App\Models\Person;
use App\Models\PersonDocument;
use App\Models\Resident;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\PersonFactory;
use Faker\Generator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Realistic but entirely FAKE data for development and demos: about 80 houses and 300 residents in
 * ~100 families, with births, deaths, arrivals, departures and moves over three years; a few partial
 * KKs (boarders), residents living elsewhere, children without KTP/KIA and people turning 17 soon.
 *
 * Everything goes through the normal Actions, so the data obeys the same rules as real entries.
 * Names, addresses and NIKs are generated (province code 99, which does not exist): no real person.
 * Needs the `ketua` account (DatabaseSeeder creates it). Run: `php artisan db:seed --class=FakeDataSeeder`.
 */
class FakeDataSeeder extends Seeder
{
    private Generator $faker;

    private User $actor;

    private CarbonImmutable $today;

    private CarbonImmutable $goLive;

    /** @var list<string> */
    private array $unitIds = [];

    private int $kkSerial = 0;

    private int $residents = 0;

    public function run(): void
    {
        if (Person::query()->exists()) {
            $this->command?->warn('FakeDataSeeder: the database already holds people, nothing added (use migrate:fresh --seed).');

            return;
        }

        $this->faker = fake('id_ID');
        $this->faker->seed(20261223);
        mt_srand(20261223);

        $this->actor = User::query()->where('username', 'ketua')->firstOrFail();
        $this->today = CarbonImmutable::today();
        $this->goLive = $this->today->subYears(3)->startOfMonth();

        DB::transaction(function (): void {
            (new UpdateSettings)->execute([
                'rt_number' => '003', 'rw_number' => '005', 'village' => 'Sukamaju', 'district' => 'Cibeureum', 'city' => 'Kota Contoh',
                'province' => 'Jawa Barat', 'postal_code' => '40999', 'rt_head_name' => 'BAPAK KETUA RT (CONTOH)', 'rw_head_name' => 'BAPAK KETUA RW (CONTOH)',
                'go_live_date' => $this->goLive->toDateString(),
            ]);

            $this->makeUnits(80);

            $families = [];
            while ($this->residents < 300) {
                $families[] = $this->makeFamily();
            }
            for ($i = 0; $i < 6; $i++) {
                $this->makeBoarder();
            }
            for ($i = 0; $i < 4; $i++) {
                $this->makeFamilyJustTurning17();
            }

            $this->addLifeEvents($families);
        });

        // Hundreds of rows just arrived in one go: refresh the planner statistics so the dashboard and
        // report queries do not start from "these tables are empty" (a nested-loop plan took minutes in tests).
        DB::statement('ANALYZE');
    }

    private function makeUnits(int $n): void
    {
        $labels = ['Rumah Hijau', 'Rumah Pojok', 'Warung', 'Rumah Pak Haji', 'Kontrakan Biru', null, null, null, null, null];
        for ($i = 1; $i <= $n; $i++) {
            $unit = (new SaveHouseholdUnit)->execute([
                'address' => 'Gg. '.$this->faker->randomElement(['Mawar', 'Melati', 'Kenanga', 'Anggrek', 'Dahlia']).' No. '.$i,
                'label' => $this->faker->randomElement($labels),
                'owner_name' => strtoupper($this->faker->name()),
                'latitude' => -6.9 + $i * 0.0001, 'longitude' => 107.6 + $i * 0.0001,
            ])->model;
            $this->unitIds[] = $unit->id;
        }
    }

    /** @return array{card: FamilyCard, residents: list<Resident>, arrival: CarbonImmutable, unit: string} */
    private function makeFamily(): array
    {
        $roll = mt_rand(1, 100);
        $arrival = mt_rand(1, 100) <= 80 ? $this->goLive : $this->goLive->addDays(mt_rand(30, (int) $this->goLive->diffInDays($this->today->subDays(30))));

        $headSex = mt_rand(1, 100) <= 75 ? Sex::Male : Sex::Female;
        $head = $this->person($headSex, $this->today->subYears(mt_rand(26, 72))->subDays(mt_rand(0, 364)));
        $surname = (string) $this->faker->lastName();
        $members = [[$head, 'head', 'married_registered']];

        $withSpouse = $roll > 18 && ! ($roll > 93);
        if ($withSpouse) {
            $spouseSex = $headSex === Sex::Male ? Sex::Female : Sex::Male;
            $age = max(20, $this->age($head) + mt_rand(-6, 4));
            $members[] = [$this->person($spouseSex, $this->today->subYears($age)->subDays(mt_rand(0, 364)), $surname), $spouseSex === Sex::Female ? 'wife' : 'husband', 'married_registered'];
        }

        $headAge = $this->age($head);
        if ($withSpouse && $headAge >= 28) {
            $children = $roll > 65 ? mt_rand(0, 1) : mt_rand(1, 3);
            for ($i = 0; $i < $children; $i++) {
                $maxAge = min($headAge - 20, 30);
                $birth = $this->today->subYears(mt_rand(0, $maxAge))->subDays(mt_rand(0, 364));
                if ($birth->greaterThan($this->today->subDays(45))) {
                    $birth = $this->today->subDays(60);
                }
                $members[] = [$this->person(mt_rand(0, 1) ? Sex::Male : Sex::Female, $birth, $surname), 'child', 'single'];
            }
        }
        if ($roll > 82 && $roll <= 92 && $headAge >= 40) {
            $parentSex = mt_rand(0, 1) ? Sex::Male : Sex::Female;
            $members[] = [$this->person($parentSex, $this->today->subYears($headAge + mt_rand(22, 30))), 'parent', 'widowed'];
        }

        $unit = $this->unitIds[$this->residents < 240 ? intdiv(count($this->unitIds) * $this->residents, 330) % count($this->unitIds) : mt_rand(0, count($this->unitIds) - 1)];
        $card = (new SaveFamilyCard)->execute([
            'family_card_number' => $this->kkNumber(), 'head_name' => $head->full_name, 'address' => HouseholdUnit::query()->whereKey($unit)->value('address'),
            'rt' => '003', 'rw' => '005', 'village' => 'Sukamaju', 'district' => 'Cibeureum', 'city' => 'Kota Contoh', 'province' => 'Jawa Barat',
            'issued_on' => $this->today->subDays(mt_rand(60, 1500))->toDateString(), 'is_partial' => false,
        ])->model;

        $hasKk = mt_rand(1, 100) <= 90;
        $residents = [];
        foreach ($members as $i => [$person, $relationship, $marital]) {
            $person = $this->save($person, ['marital_status' => $marital]);
            $born = CarbonImmutable::parse($person->birth_date);
            $firstDay = $arrival;
            $isBirth = $born->greaterThan($this->goLive) && $born->greaterThanOrEqualTo($arrival);
            $type = $isBirth ? 'birth' : ($arrival->equalTo($this->goLive) ? 'initial' : 'move_in');
            $when = $isBirth ? $born : $firstDay;

            $residents[] = (new RegisterResident)->execute(
                $person,
                [
                    'legal_address' => 'in_rt', 'living_arrangement' => $this->faker->randomElement(['own_home', 'own_home', 'rented_house']),
                    'lives_here' => ! ($relationship === 'child' && $this->age($person) >= 18 && mt_rand(1, 100) <= 12), // a student away
                ],
                ['type' => $type, 'occurred_on' => $when->toDateString(), 'to_household_unit_id' => $unit],
                $this->actor,
            );
            $this->residents++;

            (new AddFamilyCardMember)->execute($card, $person, ['relationship' => $relationship, 'sequence' => $i + 1, 'joined_on' => $when->toDateString()]);
            $this->addDocuments($person, $card, $hasKk);
        }

        return ['card' => $card, 'residents' => $residents, 'arrival' => $arrival, 'unit' => $unit];
    }

    /** A lodger whose KTP/KK address is elsewhere: partial KK, no KK expected on the checklist. */
    private function makeBoarder(): void
    {
        $person = $this->save($this->person(mt_rand(0, 1) ? Sex::Male : Sex::Female, $this->today->subYears(mt_rand(18, 30))->subDays(mt_rand(0, 300))), ['marital_status' => 'single']);
        $card = (new SaveFamilyCard)->execute([
            'family_card_number' => $this->kkNumber(), 'head_name' => strtoupper($this->faker->name()), 'address' => 'Jl. Asal No. '.mt_rand(1, 99).', Kota Lain',
            'city' => 'Kota Lain', 'issued_on' => $this->today->subDays(mt_rand(100, 1500))->toDateString(), 'is_partial' => true,
        ])->model;

        $arrival = $this->goLive->addDays(mt_rand(10, 800));
        (new RegisterResident)->execute(
            $person,
            ['legal_address' => 'elsewhere', 'living_arrangement' => 'boarding', 'stay_reason' => $this->faker->randomElement(['work', 'study']), 'lives_here' => true],
            ['type' => 'move_in', 'occurred_on' => $arrival->toDateString(), 'to_household_unit_id' => $this->unitIds[mt_rand(0, count($this->unitIds) - 1)]],
            $this->actor,
        );
        $this->residents++;
        (new AddFamilyCardMember)->execute($card, $person, ['relationship' => 'child']);
        $this->addDocuments($person, $card, true);
    }

    /** A teenager whose 17th birthday falls within the next 90 days: shows up on "turning 17 soon". */
    private function makeFamilyJustTurning17(): void
    {
        $birth = $this->today->subYears(17)->addDays(mt_rand(10, 80));
        $person = $this->save($this->person(mt_rand(0, 1) ? Sex::Male : Sex::Female, $birth), ['marital_status' => 'single']);
        $card = (new SaveFamilyCard)->execute([
            'family_card_number' => $this->kkNumber(), 'head_name' => strtoupper($this->faker->name()), 'address' => 'Gg. Teen No. '.mt_rand(1, 99),
            'rt' => '003', 'rw' => '005', 'village' => 'Sukamaju', 'issued_on' => $this->today->subYears(2)->toDateString(),
        ])->model;
        (new RegisterResident)->execute(
            $person,
            ['legal_address' => 'in_rt', 'living_arrangement' => 'own_home'],
            ['type' => 'initial', 'occurred_on' => $this->goLive->toDateString(), 'to_household_unit_id' => $this->unitIds[mt_rand(0, count($this->unitIds) - 1)]],
            $this->actor,
        );
        $this->residents++;
        (new AddFamilyCardMember)->execute($card, $person, ['relationship' => 'child']);
        $this->addDocuments($person, $card, true);
    }

    /**
     * Deaths among the elderly, whole families moving out, and houses changed inside the RT.
     *
     * @param  list<array{card: FamilyCard, residents: list<Resident>, arrival: CarbonImmutable, unit: string}>  $families
     */
    private function addLifeEvents(array $families): void
    {
        $vacant = $this->unitIds;
        // A date after `$after` (always later than go-live) and at least 5 days ago.
        $dated = function (CarbonImmutable $after): string {
            $room = max(1, (int) $after->diffInDays($this->today->subDays(5)));

            return $after->addDays(mt_rand(1, $room))->toDateString();
        };

        // Deaths: the oldest residents.
        // Chosen by a stable key (not table order, not UUIDs: ids made in the same millisecond have no fixed order).
        $elderly = Resident::query()->with('person')
            ->whereHas('person', fn ($q) => $q->whereDate('birth_date', '<', $this->today->subYears(68)->toDateString()))->get()
            ->sortBy(fn (Resident $r) => ($r->person?->birth_date?->toDateString() ?? '').'|'.$r->person?->full_name)
            ->values();
        // Every k-th of them: Collection::shuffle() ignores the seed (it uses PHP's secure random engine).
        $step = max(1, intdiv($elderly->count(), 9));
        $elderly = $elderly->filter(fn (Resident $r, int $i): bool => $i % $step === 0)->take(9);
        foreach ($elderly as $resident) {
            $date = $dated($this->firstEntry($resident));
            (new RecordMutation)->execute($resident, ['type' => 'death', 'occurred_on' => $date], $this->actor);
            $member = $resident->person?->currentMembership;
            if ($member !== null && ($member->joined_on === null || $member->joined_on->toDateString() <= $date)) {
                (new EndFamilyCardMembership)->execute($member, $date, 'death');
            }
        }

        // Whole families moving out, and others moving to a different house in the RT.
        foreach (array_slice($families, 5, 6) as $family) {
            $this->tryMove($family, 'move_out', $dated($this->latestEntry($family['residents'])), null);
        }
        foreach (array_slice($families, 20, 5) as $family) {
            $this->tryMove($family, 'move_within', $dated($this->latestEntry($family['residents'])), $vacant[mt_rand(0, count($vacant) - 1)]);
        }
    }

    /**
     * @param  array{card: FamilyCard, residents: list<Resident>, arrival: CarbonImmutable, unit: string}  $family
     */
    private function tryMove(array $family, string $type, string $date, ?string $unit): void
    {
        // Earlier deaths may have taken everyone in this family.
        if (! Resident::query()->whereIn('id', array_map(fn (Resident $r) => $r->id, $family['residents']))->where('status', ResidentStatus::Active->value)->exists()) {
            return;
        }

        $data = ['type' => $type, 'occurred_on' => $date];
        if ($unit !== null) {
            $data['to_household_unit_id'] = $unit;
        }
        if ($type === 'move_out') {
            $data['external_address'] = 'Kota Lain';
        }
        (new MoveFamily)->execute($family['card'], $data, $this->actor);
    }

    private function firstEntry(Resident $resident): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $resident->mutations()->min('occurred_on'));
    }

    /** The day by which every member of the family is registered (a newborn arrives after its parents). */
    /** @param list<Resident> $residents */
    private function latestEntry(array $residents): CarbonImmutable
    {
        return collect($residents)->map(fn (Resident $r) => $this->firstEntry($r))->max() ?? $this->goLive;
    }

    private function person(Sex $sex, CarbonImmutable $birth, ?string $surname = null): Person
    {
        $first = strtoupper((string) $this->faker->firstName($sex->value));
        $last = strtoupper($surname ?? (string) $this->faker->lastName());

        return new Person([
            'nik' => PersonFactory::fakeNik($birth, $sex), 'full_name' => "{$first} {$last}", 'birth_place' => strtoupper((string) $this->faker->city()),
            'birth_date' => $birth, 'sex' => $sex, 'religion' => $this->faker->randomElement(['islam', 'islam', 'islam', 'islam', 'protestant', 'catholic', 'hindu', 'buddhist']),
            'education' => $this->education($birth), 'occupation' => $this->occupation($birth), 'nationality' => 'wni',
        ]);
    }

    /** @param array<string, mixed> $extra */
    private function save(Person $draft, array $extra = []): Person
    {
        $data = array_filter([...$draft->getAttributes(), ...$extra], fn ($v) => $v !== null);
        $data['birth_date'] = CarbonImmutable::parse($data['birth_date'])->toDateString();
        // A baby has no NIK yet.
        if ($this->age($draft) < 1) {
            unset($data['nik']);
        }
        unset($data['field_sources'], $data['nationality']);

        return (new SavePerson)->execute($data, source: ['doc' => 'kk', 'issued_on' => $this->today->subDays(mt_rand(60, 1200))->toDateString()])->model;
    }

    private function addDocuments(Person $person, FamilyCard $card, bool $hasKk): void
    {
        $age = $this->age($person);
        $issued = fn (): string => $this->today->subDays(mt_rand(30, 1500))->toDateString();
        $add = function (string $type, ?string $cardId = null) use ($person, $issued): void {
            $date = $issued();
            PersonDocument::query()->create(['person_id' => $person->id, 'document_type' => $type, 'family_card_id' => $cardId, 'issued_on' => $date, 'received_on' => $date, 'recorded_by' => $this->actor->id]);
        };

        if ($hasKk && ! $card->is_partial) {
            $add('kk', $card->id);
        } elseif ($card->is_partial) {
            $add('kk', $card->id);
        }
        if ($age >= 17 && mt_rand(1, 100) <= 92) {
            $add('ktp');
        }
        if ($age < 17 && $age >= 1 && mt_rand(1, 100) <= 70) {
            $add('kia');
        }
    }

    private function age(Person $person): int
    {
        return (int) CarbonImmutable::parse($person->birth_date)->diffInYears($this->today);
    }

    private function kkNumber(): string
    {
        $this->kkSerial++;

        return sprintf('99%02d%02d%08d%02d', mt_rand(1, 9), mt_rand(1, 9), $this->kkSerial, 0);
    }

    private function education(CarbonImmutable $birth): string
    {
        $age = (int) $birth->diffInYears($this->today);

        return match (true) {
            $age < 6 => 'none', $age < 12 => 'primary', $age < 15 => 'junior_high', $age < 18 => 'senior_high',
            default => $this->faker->randomElement(['primary', 'junior_high', 'senior_high', 'senior_high', 'diploma_3', 'diploma_4_bachelor']),
        };
    }

    private function occupation(CarbonImmutable $birth): ?string
    {
        $age = (int) $birth->diffInYears($this->today);

        return match (true) {
            $age < 6 => null, $age < 22 => 'PELAJAR/MAHASISWA', $age > 65 => 'PENSIUNAN',
            default => $this->faker->randomElement(['KARYAWAN SWASTA', 'WIRASWASTA', 'MENGURUS RUMAH TANGGA', 'GURU', 'BURUH HARIAN LEPAS', 'PEDAGANG']),
        };
    }
}
