<?php

use App\Actions\Mutations\RecordMutation;
use App\Actions\Residents\RegisterResident;
use App\Models\FamilyCard;
use App\Models\FamilyCardMember;
use App\Models\HouseholdUnit;
use App\Models\Person;
use App\Models\Resident;
use App\Models\Setting;
use App\Models\User;
use App\Support\Documents\DocumentChecklist;
use App\Support\Reports\Dashboard;
use App\Support\Reports\Population;
use App\Support\Reports\ReportCatalog;
use App\Support\Reports\ReportRenderer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

const RPT_TODAY = '2027-09-15';

beforeEach(function () {
    $this->travelTo(Carbon::parse(RPT_TODAY.' 10:00', 'Asia/Jakarta'));
    Setting::current()->update(['go_live_date' => '2027-01-01', 'rt_number' => '003', 'rw_number' => '005', 'rt_head_name' => 'PAK RT TEST']);
    $this->today = CarbonImmutable::parse(RPT_TODAY);
});

function rptAs(User $user): TestCase
{
    $token = test()->postJson('/api/v1/auth/login', ['username' => $user->username, 'password' => 'password', 'device_name' => 'Test phone'])->assertOk()->json('token');
    app('auth')->forgetGuards();

    return test()->flushHeaders()->withToken($token);
}

/** An active resident, born on $birth (YYYY-MM-DD), in a house of its own unless given. */
function rptResident(string $birth, string $sex = 'male', array $resident = [], array $person = []): Resident
{
    return Resident::factory()->create([
        'legal_address' => 'in_rt', 'lives_here' => true, 'living_arrangement' => 'own_home', 'status' => 'active',
        'household_unit_id' => HouseholdUnit::factory()->create()->id, ...$resident,
        'person_id' => Person::factory()->create(['birth_date' => $birth, 'sex' => $sex, 'marital_status' => 'single', 'religion' => 'islam', ...$person])->id,
    ]);
}

describe('the dashboard', function () {
    it('counts active residents only, by sex, age group, address and arrangement', function () {
        rptResident('2025-01-01', 'female');                                                  // 2 years
        rptResident('2015-05-05', 'male');                                                    // 12
        rptResident('1990-01-01', 'male', ['lives_here' => false]);                           // 37, away
        rptResident('1950-01-01', 'female', ['legal_address' => 'elsewhere', 'living_arrangement' => 'boarding']);
        rptResident('1990-01-01', 'male', ['status' => 'moved_out']);
        rptResident('1990-01-01', 'male', ['status' => 'deceased']);

        $d = (new Dashboard)->compute($this->today);

        expect($d['residents'])->toMatchArray(['active' => 4, 'living_here' => 3, 'not_living_here' => 1])
            ->and($d['by_sex'])->toBe(['male' => 2, 'female' => 2])
            ->and($d['by_age_group'])->toMatchArray(['0-4' => 1, '5-14' => 1, '15-64' => 1, '65+' => 1, 'unknown' => 0])
            ->and($d['by_legal_address'])->toMatchArray(['in_rt' => 3, 'elsewhere' => 1])
            ->and($d['by_living_arrangement'])->toMatchArray(['own_home' => 3, 'boarding' => 1])
            ->and($d['by_religion']['islam'])->toBe(4)
            ->and($d['household_units']['occupied'])->toBe(4);
    });

    it('counts a voter at 17 or when married, and not before', function () {
        rptResident('2010-09-15');                                            // 17 today
        rptResident('2010-09-16');                                            // 17 tomorrow
        rptResident('2008-01-01', 'female', person: ['marital_status' => 'married_registered']);
        rptResident('2000-01-01', person: ['marital_status' => 'single']);
        rptResident('2009-01-01', person: ['marital_status' => 'married_registered']); // 18 and married: once

        expect((new Population($this->today))->voters())->toBe(4);
    });

    it('counts a person without a birth date in "unknown" and still in the total', function () {
        rptResident('1990-01-01');
        rptResident('1990-01-01', person: ['birth_date' => null]);

        $d = (new Dashboard)->compute($this->today);

        expect($d['residents']['active'])->toBe(2)->and($d['by_age_group']['unknown'])->toBe(1);
    });

    it('counts a family card only while it has an active resident as a current member', function () {
        $in = rptResident('1990-01-01');
        $gone = rptResident('1990-01-01', resident: ['status' => 'moved_out']);
        $ended = rptResident('1990-01-01');
        $cardIn = FamilyCard::factory()->create();
        $cardGone = FamilyCard::factory()->create();
        $cardEnded = FamilyCard::factory()->create();
        FamilyCardMember::factory()->create(['family_card_id' => $cardIn->id, 'person_id' => $in->person_id, 'left_on' => null]);
        FamilyCardMember::factory()->create(['family_card_id' => $cardGone->id, 'person_id' => $gone->person_id, 'left_on' => null]);
        FamilyCardMember::factory()->create(['family_card_id' => $cardEnded->id, 'person_id' => $ended->person_id, 'left_on' => '2027-03-01']);

        expect((new Dashboard)->compute($this->today)['family_cards'])->toBe(1);
    });

    it('agrees with the monthly report and the population summary on the number of residents', function () {
        $actor = User::factory()->head()->create();
        $a = (new RegisterResident)->execute(
            Person::factory()->create(['birth_date' => '1990-01-01', 'sex' => 'male']),
            ['legal_address' => 'in_rt', 'living_arrangement' => 'own_home'],
            ['type' => 'initial', 'occurred_on' => '2027-01-01', 'to_household_unit_id' => HouseholdUnit::factory()->create()->id],
            $actor,
        );
        $b = (new RegisterResident)->execute(
            Person::factory()->create(['birth_date' => '1991-01-01', 'sex' => 'female']),
            ['legal_address' => 'in_rt', 'living_arrangement' => 'own_home'],
            ['type' => 'initial', 'occurred_on' => '2027-01-01', 'to_household_unit_id' => HouseholdUnit::factory()->create()->id],
            $actor,
        );
        (new RecordMutation)->execute($a, ['type' => 'death', 'occurred_on' => '2027-09-10'], $actor);

        $dashboard = (new Dashboard)->compute($this->today);
        $r2 = app(ReportCatalog::class)->build('r2', ['month' => '2027-09'], $this->today);
        $r1 = app(ReportCatalog::class)->build('r1', [], $this->today);

        expect($dashboard['month']['deaths'])->toBe(1)
            ->and($r1->tables[0]->footer[3])->toBe($dashboard['residents']['active'])
            ->and(collect($r1->tables)->every(fn ($t) => $t->footer[count($t->footer) - 1] === $dashboard['residents']['active']))->toBeTrue();
        // R2's last row is the ending population (all residents, total column).
        expect($r2->tables[0]->rows[5][3])->toBe($dashboard['residents']['active'])->toBe(1)
            ->and($b->fresh()->status->value)->toBe('active');
    });
});

describe('the reports', function () {
    it('R2 follows the ledger and renders its own view', function () {
        $r = app(ReportCatalog::class)->build('r2', ['month' => '2027-09'], $this->today);

        expect($r->view)->toBe('reports.r2-mutations')->and($r->tables[0]->rows)->toHaveCount(6)->and($r->subtitle)->toContain('September 2027');
    });

    it('R2 refuses a month in the future and a malformed month', function () {
        expect(fn () => app(ReportCatalog::class)->build('r2', ['month' => '2027-10'], $this->today))->toThrow(ValidationException::class)
            ->and(fn () => app(ReportCatalog::class)->build('r2', ['month' => 'sept'], $this->today))->toThrow(ValidationException::class);
    });

    it('R3 lists current members of cards in the RT and leaves out cards that moved away', function () {
        $head = rptResident('1980-01-01', person: ['full_name' => 'BUDI SANTOSO']);
        $child = rptResident('2015-01-01', person: ['full_name' => 'ANI SANTOSO']);
        $card = FamilyCard::factory()->create(['head_name' => 'BUDI SANTOSO']);
        FamilyCardMember::factory()->create(['family_card_id' => $card->id, 'person_id' => $head->person_id, 'relationship' => 'head', 'left_on' => null]);
        FamilyCardMember::factory()->create(['family_card_id' => $card->id, 'person_id' => $child->person_id, 'relationship' => 'child', 'left_on' => null]);
        $away = rptResident('1980-01-01', resident: ['status' => 'moved_out'], person: ['full_name' => 'ORANG PINDAH']);
        $awayCard = FamilyCard::factory()->create(['head_name' => 'ORANG PINDAH']);
        FamilyCardMember::factory()->create(['family_card_id' => $awayCard->id, 'person_id' => $away->person_id, 'left_on' => null]);

        $rows = app(ReportCatalog::class)->build('r3', [], $this->today)->tables[0]->rows;

        expect($rows)->toHaveCount(2)
            ->and(collect($rows)->pluck(3)->all())->toContain('BUDI SANTOSO', 'ANI SANTOSO')->not->toContain('ORANG PINDAH')
            ->and(collect($rows)->pluck(4)->all())->toContain('Kepala keluarga', 'Anak');
    });

    it('R4 lists every house, vacant ones too, with active occupants only', function () {
        $busy = HouseholdUnit::factory()->create(['label' => 'AAA']);
        $empty = HouseholdUnit::factory()->create(['label' => 'BBB']);
        rptResident('1990-01-01', resident: ['household_unit_id' => $busy->id], person: ['full_name' => 'PENGHUNI SATU']);
        rptResident('1990-01-01', resident: ['household_unit_id' => $busy->id, 'status' => 'moved_out'], person: ['full_name' => 'SUDAH PINDAH']);

        $rows = collect(app(ReportCatalog::class)->build('r4', [], $this->today)->tables[0]->rows);

        $busyRow = $rows->firstWhere(0, 'AAA');
        expect($busyRow[3])->toBe('PENGHUNI SATU')->and($busyRow[4])->toBe(1)
            ->and($rows->firstWhere(0, 'BBB')[3])->toBe('(kosong)');
    });

    it('R5 builds the ready-made lists from the right people', function () {
        $baby = rptResident('2025-03-01', person: ['full_name' => 'BAYI']);
        $five = rptResident('2022-09-15', person: ['full_name' => 'LIMA']);          // 5 today: not under 5
        $elder = rptResident('1960-09-15', person: ['full_name' => 'LANSIA']);        // 67
        $sixty = rptResident('1967-09-15', person: ['full_name' => 'ENAMPULUH']);     // 60 today
        $young = rptResident('1990-01-01', person: ['full_name' => 'DEWASA']);
        $away = rptResident('1990-01-01', resident: ['lives_here' => false], person: ['full_name' => 'DI LUAR']);
        $gone = rptResident('1950-01-01', resident: ['status' => 'deceased'], person: ['full_name' => 'MENINGGAL']);
        $names = fn (string $list) => collect(app(ReportCatalog::class)->build('r5', ['list' => $list], $this->today)->tables[0]->rows)->pluck(1)->all();

        expect($names('under_5'))->toBe(['BAYI'])
            ->and($names('elderly'))->toEqualCanonicalizing(['LANSIA', 'ENAMPULUH'])
            ->and($names('not_living_here'))->toBe(['DI LUAR'])
            ->and($names('voters'))->toEqualCanonicalizing(['LANSIA', 'ENAMPULUH', 'DEWASA', 'DI LUAR'])
            ->and($names('custom'))->toHaveCount(6)->not->toContain('MENINGGAL');
    });

    it('R5 leaves the NIK out unless asked, and checks the document key', function () {
        rptResident('1990-01-01', person: ['nik' => '9901011705900001']);
        $without = app(ReportCatalog::class)->build('r5', ['list' => 'custom'], $this->today)->tables[0];
        $with = app(ReportCatalog::class)->build('r5', ['list' => 'custom', 'include_nik' => '1'], $this->today)->tables[0];

        expect($without->columns)->not->toContain('NIK')->and(json_encode($without->rows))->not->toContain('9901011705900001')
            ->and($with->columns)->toContain('NIK')->and(json_encode($with->rows))->toContain('9901011705900001')
            ->and(fn () => app(ReportCatalog::class)->build('r5', ['list' => 'documents', 'key' => 'nope'], $this->today))->toThrow(ValidationException::class)
            ->and(fn () => app(ReportCatalog::class)->build('r5', ['list' => 'nope'], $this->today))->toThrow(ValidationException::class);
    });

    it('R5 documents list holds exactly the people the checklist counts', function () {
        rptResident('1990-01-01');
        rptResident('2015-01-01');

        $rows = app(ReportCatalog::class)->build('r5', ['list' => 'documents', 'key' => 'ktp_missing'], $this->today)->tables[0]->rows;

        expect($rows)->toHaveCount(DocumentChecklist::counts($this->today)['ktp_missing']);
    });
});

describe('rendering', function () {
    it('makes a PDF and a workbook for every report', function (string $id) {
        rptResident('1990-01-01', person: ['full_name' => 'ADI Ñandú']);
        $report = app(ReportCatalog::class)->build($id, ['list' => 'custom'], $this->today);
        $renderer = app(ReportRenderer::class);

        $xlsx = $renderer->xlsx($report);

        expect(substr($renderer->pdf($report), 0, 4))->toBe('%PDF')
            ->and(file_get_contents($xlsx, length: 2))->toBe('PK');
        @unlink($xlsx);
    })->with(['r1', 'r2', 'r3', 'r4', 'r5']);
});

describe('GET /reports/{id}', function () {
    beforeEach(function () {
        $this->head = User::factory()->head()->create();
        rptResident('1990-01-01', person: ['full_name' => 'WARGA UJI']);
    });

    it('needs a token', function () {
        $this->flushHeaders()->getJson('/api/v1/reports/r1?format=pdf')->assertUnauthorized();
    });

    it('is open to every active role and closed to a deactivated user', function () {
        foreach (['secretary', 'treasurer', 'superuser'] as $role) {
            rptAs(User::factory()->{$role}()->create())->get('/api/v1/reports/r1?format=pdf')->assertOk();
        }
        rptAs($this->head)->get('/api/v1/reports/r1?format=pdf')->assertOk();

        $user = User::factory()->secretary()->create();
        $client = rptAs($user);
        $user->update(['is_active' => false]);
        app('auth')->forgetGuards();
        $client->getJson('/api/v1/reports/r1?format=pdf')->assertUnauthorized();
    });

    it('sends a PDF with the right headers', function () {
        $response = rptAs($this->head)->get('/api/v1/reports/r1?format=pdf');

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect($response->headers->get('Content-Disposition'))->toContain('satu-rt-r1-20270915.pdf')
            ->and(substr($response->getContent(), 0, 4))->toBe('%PDF');
    });

    it('sends an Excel file', function () {
        $response = rptAs($this->head)->get('/api/v1/reports/r4?format=xlsx');

        $response->assertOk();
        expect($response->headers->get('Content-Disposition'))->toContain('satu-rt-r4-20270915.xlsx');
    });

    it('validates the format, the report id and the report parameters', function () {
        rptAs($this->head)->getJson('/api/v1/reports/r1')->assertUnprocessable()->assertJsonValidationErrors('format');
        rptAs($this->head)->getJson('/api/v1/reports/r1?format=docx')->assertUnprocessable()->assertJsonValidationErrors('format');
        rptAs($this->head)->getJson('/api/v1/reports/r9?format=pdf')->assertNotFound();
        rptAs($this->head)->getJson('/api/v1/reports/r2?format=pdf&month=2028-01')->assertUnprocessable()->assertJsonValidationErrors('month');
        rptAs($this->head)->getJson('/api/v1/reports/r5?format=pdf&list=documents')->assertUnprocessable()->assertJsonValidationErrors('key');
    });

    it('writes an export to the audit log without names, numbers or search text', function () {
        rptAs($this->head)->get('/api/v1/reports/r5?format=pdf&list=custom&search=warga&include_nik=1')->assertOk();

        $log = Activity::query()->where('event', 'report_exported')->latest('id')->firstOrFail();
        $props = $log->properties->toArray();

        expect($props['report'])->toBe('r5')->and($props['format'])->toBe('pdf')->and($props['rows'])->toBe(1)
            ->and($props['params'])->toMatchArray(['list' => 'custom', 'include_nik' => '1'])->not->toHaveKey('search')
            ->and($log->causer_id)->toBe($this->head->id)
            ->and(json_encode($props))->not->toContain('WARGA UJI');
    });

    it('keeps unknown query keys out of the audit log and rejects malformed filters', function () {
        rptAs($this->head)->get('/api/v1/reports/r5?format=pdf&list=custom&sex=male&mystery=nama-orang&age_min=18')->assertOk();

        $props = Activity::query()->where('event', 'report_exported')->latest('id')->firstOrFail()->properties->toArray();
        expect($props['params'])->toBe(['list' => 'custom', 'sex' => 'male', 'age_min' => '18']);

        $client = rptAs($this->head); // one login: the login endpoint is rate limited
        foreach (['household_unit_id=abc', 'age_min=-1', 'age_max=old', 'sex=x', 'status=gone', 'lives_here=maybe', 'list=nope', 'key=nope'] as $bad) {
            $client->getJson("/api/v1/reports/r5?format=pdf&{$bad}")->assertUnprocessable();
        }
    });

    it('rejects malformed filters on the resident list instead of failing in the database', function () {
        rptAs($this->head)->getJson('/api/v1/residents?household_unit_id=abc')->assertUnprocessable()->assertJsonValidationErrors('household_unit_id');
        rptAs($this->head)->getJson('/api/v1/residents?age_min=x')->assertUnprocessable();
        rptAs($this->head)->getJson('/api/v1/residents?sex=female')->assertOk();
    });

    it('leaves no temporary file behind after an Excel download', function () {
        $before = glob(sys_get_temp_dir().'/satu-rt-*') ?: [];

        $response = rptAs($this->head)->get('/api/v1/reports/r1?format=xlsx')->assertOk();
        ob_start();
        $response->baseResponse->sendContent(); // a test client never sends the file; sending it is what deletes it
        $body = ob_get_clean();

        expect(substr((string) $body, 0, 2))->toBe('PK')->and(glob(sys_get_temp_dir().'/satu-rt-*') ?: [])->toBe($before);
    });

    it('does not log a failed export', function () {
        rptAs($this->head)->getJson('/api/v1/reports/r2?format=pdf&month=2028-01')->assertUnprocessable();

        expect(Activity::query()->where('event', 'report_exported')->count())->toBe(0);
    });

    it('serves the dashboard', function () {
        rptAs($this->head)->getJson('/api/v1/dashboard')->assertOk()
            ->assertJsonPath('data.residents.active', 1)->assertJsonPath('data.as_of', RPT_TODAY);
    });
});
