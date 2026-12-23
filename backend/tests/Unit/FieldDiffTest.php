<?php

use App\Enums\Sex;
use App\Support\Documents\FieldChange;
use App\Support\Documents\FieldDiff;
use Carbon\CarbonImmutable;

/** @return array{changes: list<FieldChange>, confirmed: list<string>} */
function diffOf(array $current, array $incoming, array $sources, ?string $issuedOn, array $fields = ['occupation', 'education']): array
{
    return FieldDiff::compare($current, $incoming, $sources, $issuedOn, $fields);
}

it('takes a newer print and keeps an older one by default', function () {
    $sources = ['occupation' => ['doc' => 'ktp', 'issued_on' => '2025-03-01']];

    $newer = diffOf(['occupation' => 'GURU'], ['occupation' => 'PETANI'], $sources, '2026-01-01')['changes'][0];
    $older = diffOf(['occupation' => 'GURU'], ['occupation' => 'PETANI'], $sources, '2024-01-01')['changes'][0];

    expect($newer->default)->toBe('new')->and($older->default)->toBe('keep')
        ->and($newer->old)->toBe('GURU')->and($newer->new)->toBe('PETANI')
        ->and($newer->sourceDoc)->toBe('ktp')->and($newer->sourceIssuedOn)->toBe('2025-03-01')
        ->and($newer->isConflict())->toBeTrue();
});

it('gives no default when a date is missing or equal', function (?string $sourceDate, ?string $docDate) {
    $change = diffOf(['occupation' => 'GURU'], ['occupation' => 'PETANI'], ['occupation' => ['doc' => 'ktp', 'issued_on' => $sourceDate]], $docDate)['changes'][0];

    expect($change->default)->toBeNull();
})->with([
    'equal dates' => ['2025-03-01', '2025-03-01'],
    'stored value has no date (typed by hand)' => [null, '2026-01-01'],
    'document has no date' => ['2025-03-01', null],
    'neither has a date' => [null, null],
]);

it('takes the new value when there is nothing to protect', function () {
    $gap = diffOf(['occupation' => null], ['occupation' => 'GURU'], [], null)['changes'][0];
    $unknownOrigin = diffOf(['occupation' => 'PETANI'], ['occupation' => 'GURU'], [], '2026-01-01')['changes'][0];

    expect($gap->default)->toBe('new')->and($gap->isConflict())->toBeFalse()
        ->and($unknownOrigin->default)->toBe('new')->and($unknownOrigin->isConflict())->toBeTrue();
});

it('ignores fields the document does not carry', function () {
    $result = diffOf(['occupation' => 'GURU', 'education' => 'primary'], ['occupation' => null, 'education' => ''], [], '2026-01-01');

    expect($result['changes'])->toBe([])->and($result['confirmed'])->toBe([]);
});

it('treats differences in case and spacing as no difference', function () {
    $result = diffOf(['occupation' => 'Guru  Sekolah'], ['occupation' => 'GURU SEKOLAH '], ['occupation' => ['doc' => 'ktp', 'issued_on' => '2025-01-01']], '2026-01-01');

    expect($result['changes'])->toBe([]);
});

it('compares enums and dates by their stored value', function () {
    $result = FieldDiff::compare(
        ['sex' => Sex::Male, 'birth_date' => CarbonImmutable::parse('1990-05-17')],
        ['sex' => 'male', 'birth_date' => '1990-05-17'],
        [], '2026-01-01', ['sex', 'birth_date'],
    );

    expect($result['changes'])->toBe([]);
});

it('confirms an equal value only when the document is dated later than its source', function () {
    $sources = ['occupation' => ['doc' => 'ktp', 'issued_on' => '2025-03-01'], 'education' => ['doc' => 'manual', 'issued_on' => null]];
    $same = ['occupation' => 'GURU', 'education' => 'primary'];
    $current = $same;

    expect(diffOf($current, $same, $sources, '2026-01-01')['confirmed'])->toBe(['occupation', 'education'])   // newer, and a typed value becomes document-backed
        ->and(diffOf($current, $same, $sources, '2025-03-01')['confirmed'])->toBe(['education'])              // equal date: the dated source stays
        ->and(diffOf($current, $same, $sources, '2024-01-01')['confirmed'])->toBe(['education'])
        ->and(diffOf($current, $same, $sources, null)['confirmed'])->toBe([])                                  // no date, nothing to record
        ->and(diffOf($current, $same, [], '2026-01-01')['confirmed'])->toBe(['occupation', 'education']);      // no source yet
});

it('only looks at the requested fields', function () {
    $result = FieldDiff::compare(['occupation' => 'GURU'], ['occupation' => 'PETANI', 'education' => 'primary'], [], '2026-01-01', ['occupation']);

    expect($result['changes'])->toHaveCount(1);
});
