<?php

use App\Enums\Concerns\HasValues;

it('keeps every enum string-backed with unique values', function () {
    $files = glob(__DIR__.'/../../app/Enums/*.php');
    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        $class = 'App\\Enums\\'.basename($file, '.php');
        $values = $class::values();

        expect(in_array(HasValues::class, class_uses($class), true))->toBeTrue()
            ->and($values)->toBe(array_values(array_unique($values)))
            ->and($values)->not->toBeEmpty();
    }
});
