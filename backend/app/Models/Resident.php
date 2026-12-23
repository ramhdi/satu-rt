<?php

namespace App\Models;

use App\Enums\LegalAddress;
use App\Enums\LivingArrangement;
use App\Enums\ResidentStatus;
use App\Enums\StayReason;
use App\Models\Concerns\Syncable;
use Database\Factories\ResidentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A person's relationship with this RT (spec §6.3). `status` and `household_unit_id` are
 * derived from mutations by Actions and must not be edited directly.
 */
class Resident extends Model
{
    /** @use HasFactory<ResidentFactory> */
    use HasFactory;

    use Syncable;

    protected $guarded = [];

    /** Mirrors the column defaults (see Person). */
    protected $attributes = ['status' => 'active', 'lives_here' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'legal_address' => LegalAddress::class,
            'living_arrangement' => LivingArrangement::class,
            'stay_reason' => StayReason::class,
            'status' => ResidentStatus::class,
            'lives_here' => 'boolean',
            'expected_until' => 'date:Y-m-d',
        ];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<HouseholdUnit, $this> */
    public function householdUnit(): BelongsTo
    {
        return $this->belongsTo(HouseholdUnit::class);
    }

    /** @return HasMany<Mutation, $this> */
    public function mutations(): HasMany
    {
        return $this->hasMany(Mutation::class);
    }
}
