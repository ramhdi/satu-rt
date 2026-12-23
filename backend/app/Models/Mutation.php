<?php

namespace App\Models;

use App\Enums\MutationType;
use App\Models\Concerns\Syncable;
use Database\Factories\MutationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only population event; mistakes are voided, never edited (spec §6.3). */
class Mutation extends Model
{
    /** @use HasFactory<MutationFactory> */
    use HasFactory;

    use Syncable;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => MutationType::class,
            'occurred_on' => 'date:Y-m-d',
            'voided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Resident, $this> */
    public function resident(): BelongsTo
    {
        return $this->belongsTo(Resident::class);
    }

    /** @return BelongsTo<HouseholdUnit, $this> */
    public function fromHouseholdUnit(): BelongsTo
    {
        return $this->belongsTo(HouseholdUnit::class, 'from_household_unit_id');
    }

    /** @return BelongsTo<HouseholdUnit, $this> */
    public function toHouseholdUnit(): BelongsTo
    {
        return $this->belongsTo(HouseholdUnit::class, 'to_household_unit_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return BelongsTo<User, $this> */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }
}
