<?php

namespace App\Filament\Resources\Residents\Pages;

use App\Actions\Residents\RegisterResident;
use App\Filament\Resources\Residents\ResidentResource;
use App\Filament\Support\Domain;
use App\Models\Person;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class CreateResident extends CreateRecord
{
    protected static string $resource = ResidentResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $actor = Auth::user();
        assert($actor instanceof User);
        $person = Person::query()->whereKey($data['person_id'])->firstOrFail();

        return Domain::run(fn () => (new RegisterResident)->execute(
            $person,
            array_filter([
                'legal_address' => $data['legal_address'], 'living_arrangement' => $data['living_arrangement'], 'stay_reason' => $data['stay_reason'] ?? null,
                'expected_until' => $data['expected_until'] ?? null, 'lives_here' => $data['lives_here'] ?? true, 'phone' => $data['phone'] ?? null, 'notes' => $data['notes'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
            ['type' => $data['mutation_type'], 'occurred_on' => $data['mutation_date'], 'to_household_unit_id' => $data['mutation_unit'] ?? null],
            $actor,
        ));
    }
}
