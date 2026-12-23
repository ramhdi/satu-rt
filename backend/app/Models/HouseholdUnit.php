<?php

namespace App\Models;

use App\Enums\ResidentStatus;
use App\Models\Concerns\Syncable;
use Database\Factories\HouseholdUnitFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A physical dwelling: a house, one door of a kontrakan, a kos room (spec §6.3). */
class HouseholdUnit extends Model
{
    /** @use HasFactory<HouseholdUnitFactory> */
    use HasFactory;

    use Syncable;

    protected $guarded = [];

    /** @return HasMany<Resident, $this> */
    public function residents(): HasMany
    {
        return $this->hasMany(Resident::class);
    }

    /** @return HasMany<Resident, $this> */
    public function activeResidents(): HasMany
    {
        return $this->residents()->where('status', ResidentStatus::Active->value);
    }

    /** Display name: the label if there is one, else the address. */
    public function displayName(): string
    {
        return $this->label !== null && $this->label !== '' ? $this->label : $this->address;
    }
}
