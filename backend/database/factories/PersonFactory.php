<?php

namespace Database\Factories;

use App\Enums\Nationality;
use App\Enums\Religion;
use App\Enums\Sex;
use App\Models\Person;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Synthetic people only (privacy rule). NIKs use province code 99, which does not exist, so a
 * fake can never collide with a real one.
 *
 * @extends Factory<Person>
 */
class PersonFactory extends Factory
{
    protected $model = Person::class;

    private static int $serial = 0;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $faker = fake('id_ID');
        $sex = $faker->randomElement(Sex::cases());
        $birth = CarbonImmutable::instance($faker->dateTimeBetween('-80 years', '-1 year'));

        return [
            'nik' => self::fakeNik($birth, $sex),
            'full_name' => strtoupper($faker->name($sex->value)),
            'birth_place' => strtoupper($faker->city()),
            'birth_date' => $birth,
            'sex' => $sex,
            'religion' => Religion::Islam,
            'nationality' => Nationality::Wni,
        ];
    }

    public function withoutNik(): static
    {
        return $this->state(['nik' => null]);
    }

    /** A 16-digit NIK that is consistent with the given birth date and sex. */
    public static function fakeNik(CarbonImmutable $birth, Sex $sex): string
    {
        self::$serial = self::$serial % 9999 + 1;
        $day = $birth->day + ($sex === Sex::Female ? 40 : 0);

        return sprintf('99%02d%02d%02d%02d%02d%04d', random_int(1, 9), random_int(1, 9), $day, $birth->month, $birth->year % 100, self::$serial);
    }
}
