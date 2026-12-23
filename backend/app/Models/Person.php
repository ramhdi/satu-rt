<?php

namespace App\Models;

use App\Enums\BloodType;
use App\Enums\Education;
use App\Enums\MaritalStatus;
use App\Enums\Nationality;
use App\Enums\Religion;
use App\Enums\Sex;
use App\Models\Concerns\Syncable;
use Database\Factories\PersonFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** One row per human; only facts printed on KTP/KK/KIA (spec §6.2). */
class Person extends Model
{
    /** @use HasFactory<PersonFactory> */
    use HasFactory;

    use Syncable;

    protected $table = 'persons';

    protected $guarded = [];

    /** Mirrors the column defaults, so a just-created model equals the row (and the audit log sees no phantom change). */
    protected $attributes = ['nationality' => 'wni', 'field_sources' => '{}'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'birth_date' => 'date:Y-m-d',
            'marital_status_date' => 'date:Y-m-d',
            'sex' => Sex::class,
            'religion' => Religion::class,
            'blood_type' => BloodType::class,
            'marital_status' => MaritalStatus::class,
            'education' => Education::class,
            'nationality' => Nationality::class,
            'field_sources' => 'array',
        ];
    }

    /** @return HasOne<Resident, $this> */
    public function resident(): HasOne
    {
        return $this->hasOne(Resident::class);
    }

    /** @return HasMany<FamilyCardMember, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(FamilyCardMember::class);
    }

    /** @return HasOne<FamilyCardMember, $this> */
    public function currentMembership(): HasOne
    {
        return $this->hasOne(FamilyCardMember::class)->whereNull('left_on');
    }

    /** @return HasMany<PersonDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(PersonDocument::class);
    }
}
