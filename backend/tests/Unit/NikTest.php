<?php

use App\Enums\Sex;
use App\Support\Nik;
use Carbon\CarbonImmutable;

/** @return array{today: string, vectors: list<array<string, mixed>>} */
function nikFixture(): array
{
    $json = file_get_contents(__DIR__.'/../../../docs/fixtures/nik_vectors.json');

    return json_decode((string) $json, true, 512, JSON_THROW_ON_ERROR);
}

dataset('nik vectors', function () {
    $fixture = nikFixture();
    foreach ($fixture['vectors'] as $vector) {
        yield $vector['name'] => [$vector, $fixture['today']];
    }
});

it('matches the shared warning vectors', function (array $vector, string $today) {
    $warnings = Nik::warnings(
        $vector['nik'],
        $vector['birth_date'] !== null ? CarbonImmutable::parse($vector['birth_date']) : null,
        $vector['sex'] !== null ? Sex::from($vector['sex']) : null,
        CarbonImmutable::parse($today),
    );

    expect($warnings)->toBe($vector['warnings']);
})->with('nik vectors');

it('matches the shared parsing vectors', function (array $vector, string $today) {
    $parts = Nik::parse($vector['nik'], CarbonImmutable::parse($today));

    if ($vector['parsed'] === null) {
        expect($parts)->toBeNull();

        return;
    }

    expect($parts)->not->toBeNull()
        ->and($parts->provinceCode)->toBe($vector['parsed']['province'])
        ->and($parts->regencyCode)->toBe($vector['parsed']['regency'])
        ->and($parts->districtCode)->toBe($vector['parsed']['district'])
        ->and($parts->birthDate?->toDateString())->toBe($vector['parsed']['birth_date'])
        ->and($parts->sex->value)->toBe($vector['parsed']['sex'])
        ->and($parts->serial)->toBe($vector['parsed']['serial']);
})->with('nik vectors');
