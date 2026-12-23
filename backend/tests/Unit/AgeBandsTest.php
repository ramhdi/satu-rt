<?php

use App\Support\Reports\AgeBands;

it('puts completed years into 5-year bands up to 75+', function (?int $age, string $band) {
    expect(AgeBands::detailed($age))->toBe($band);
})->with([[0, '0-4'], [4, '0-4'], [5, '5-9'], [14, '10-14'], [17, '15-19'], [74, '70-74'], [75, '75+'], [101, '75+'], [null, 'unknown']]);

it('puts completed years into the four summary groups', function (?int $age, string $band) {
    expect(AgeBands::summary($age))->toBe($band);
})->with([[0, '0-4'], [4, '0-4'], [5, '5-14'], [14, '5-14'], [15, '15-64'], [64, '15-64'], [65, '65+'], [null, 'unknown']]);
