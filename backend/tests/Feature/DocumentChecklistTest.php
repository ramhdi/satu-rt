<?php

use App\Enums\Nationality;
use App\Enums\ResidentStatus;
use App\Models\FamilyCard;
use App\Models\Person;
use App\Models\PersonDocument;
use App\Models\Resident;
use App\Support\Documents\DocumentChecklist;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

const CHK_TODAY = '2027-09-15';

beforeEach(function () {
    $this->travelTo(Carbon::parse(CHK_TODAY.' 10:00', 'Asia/Jakarta'));
});

/** An active resident born on $birth with the given documents already recorded. */
function chkResident(?string $birth, array $docs = [], array $resident = [], array $person = []): Resident
{
    $model = Resident::factory()->create([...$resident, 'person_id' => Person::factory()->create(['birth_date' => $birth, ...$person])->id]);

    foreach ($docs as $type) {
        PersonDocument::factory()->create(['person_id' => $model->person_id, 'document_type' => $type, 'family_card_id' => $type === 'kk' ? FamilyCard::factory()->create()->id : null]);
    }

    return $model;
}

function chkIds(string $key): array
{
    return DocumentChecklist::residents($key, CarbonImmutable::parse(CHK_TODAY))->pluck('id')->all();
}

describe('KTP', function () {
    it('is missing from the day someone turns 17, not before', function () {
        $seventeenToday = chkResident('2010-09-15');
        $sixteenYesterdayTurns = chkResident('2010-09-16'); // turns 17 tomorrow
        $adult = chkResident('1990-01-01');

        $missing = chkIds('ktp_missing');

        expect($missing)->toContain($seventeenToday->id, $adult->id)->not->toContain($sixteenYesterdayTurns->id);
    });

    it('is satisfied by a KTP document and not by a KK or KIA', function () {
        $has = chkResident('1990-01-01', ['ktp']);
        $onlyKk = chkResident('1990-01-01', ['kk']);

        expect(chkIds('ktp_missing'))->not->toContain($has->id)->toContain($onlyKk->id);
    });

    it('ignores a deleted KTP record, foreigners, unknown ages and people who are gone', function () {
        $deletedDoc = chkResident('1990-01-01', ['ktp']);
        PersonDocument::query()->where('person_id', $deletedDoc->person_id)->first()->delete();
        $foreigner = chkResident('1990-01-01', person: ['nationality' => Nationality::Wna]);
        $noBirthDate = chkResident(null);
        $movedOut = chkResident('1990-01-01', resident: ['status' => ResidentStatus::MovedOut]);

        $missing = chkIds('ktp_missing');

        expect($missing)->toContain($deletedDoc->id)->not->toContain($foreigner->id, $noBirthDate->id, $movedOut->id);
    });
});

describe('KIA', function () {
    it('is missing for under 17 until a KIA is recorded', function () {
        $child = chkResident('2015-03-04');
        $hasKia = chkResident('2015-03-04', ['kia']);
        $adult = chkResident('1990-01-01');

        expect(chkIds('kia_missing'))->toContain($child->id)->not->toContain($hasKia->id, $adult->id);
    });

    it('is the exact complement of KTP by age', function () {
        $dayBefore = chkResident('2010-09-16');
        $dayOf = chkResident('2010-09-15');

        expect(chkIds('kia_missing'))->toContain($dayBefore->id)->not->toContain($dayOf->id)
            ->and(chkIds('ktp_missing'))->toContain($dayOf->id)->not->toContain($dayBefore->id);
    });
});

describe('turning 17', function () {
    it('covers the next 90 days, edges included', function () {
        $tomorrow = chkResident('2010-09-16');
        $on90 = chkResident('2010-12-14');      // turns 17 on 2027-12-14 = today + 90 days
        $on91 = chkResident('2010-12-15');      // one day too far
        $alreadyAdult = chkResident('2010-09-15');
        $child = chkResident('2020-01-01');

        $soon = chkIds('turning_17');

        expect($soon)->toContain($tomorrow->id, $on90->id)->not->toContain($on91->id, $alreadyAdult->id, $child->id);
    });

    it('does not depend on documents', function () {
        $withKia = chkResident('2010-10-01', ['kia']);

        expect(chkIds('turning_17'))->toContain($withKia->id);
    });
});

describe('KK', function () {
    it('is missing for legal residents only, until a KK is recorded', function () {
        $legal = chkResident('1990-01-01');
        $hasKk = chkResident('1990-01-01', ['kk']);
        $kos = chkResident('1999-01-01', resident: ['legal_address' => 'elsewhere', 'living_arrangement' => 'boarding']);

        expect(chkIds('kk_missing'))->toContain($legal->id)->not->toContain($hasKk->id, $kos->id);
    });

    it('applies to children too', function () {
        $child = chkResident('2020-01-01');

        expect(chkIds('kk_missing'))->toContain($child->id);
    });
});

describe('reading the checklist', function () {
    it('lists the keys that apply to one resident', function () {
        $today = CarbonImmutable::parse(CHK_TODAY);
        $nearlyAdult = chkResident('2010-10-01', ['kk']);
        $adultNoDocs = chkResident('1990-01-01');

        expect(DocumentChecklist::forResident($nearlyAdult, $today))->toBe(['kia_missing', 'turning_17'])
            ->and(DocumentChecklist::forResident($adultNoDocs, $today))->toBe(['kk_missing', 'ktp_missing']);
    });

    it('counts every key for the dashboard', function () {
        chkResident('1990-01-01');
        chkResident('2010-10-01');

        $counts = DocumentChecklist::counts(CarbonImmutable::parse(CHK_TODAY));

        expect($counts)->toBe(['kk_missing' => 2, 'ktp_missing' => 1, 'kia_missing' => 1, 'turning_17' => 1]);
    });

    it('rejects an unknown key', function () {
        DocumentChecklist::residents('passport_missing');
    })->throws(InvalidArgumentException::class);

    it('uses today\'s date in Jakarta by default', function () {
        $seventeenToday = chkResident('2010-09-15');

        expect(DocumentChecklist::residents('ktp_missing')->pluck('id')->all())->toContain($seventeenToday->id);
    });
});
