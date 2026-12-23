<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Database\Factories\FamilyCardFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The household document header (KK). The head may not be a tracked person (spec §6.2). */
class FamilyCard extends Model
{
    /** @use HasFactory<FamilyCardFactory> */
    use HasFactory;

    use Syncable;

    protected $guarded = [];

    /** Mirrors the column defaults (see Person). */
    protected $attributes = ['is_partial' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['issued_on' => 'date:Y-m-d', 'is_partial' => 'boolean'];
    }

    /**
     * Cards that still have a current member who is an active resident: the cards "in the RT" today.
     *
     * @param  Builder<FamilyCard>  $query
     */
    public function scopeInRt(Builder $query): void
    {
        $query->whereExists(fn ($q) => $q->selectRaw('1')->from('family_card_members as m')
            ->join('residents as r', 'r.person_id', '=', 'm.person_id')
            ->whereColumn('m.family_card_id', 'family_cards.id')
            ->whereNull('m.deleted_at')->whereNull('m.left_on')
            ->whereNull('r.deleted_at')->where('r.status', 'active'));
    }

    /** @return BelongsTo<Person, $this> */
    public function headPerson(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'head_person_id');
    }

    /** @return HasMany<FamilyCardMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(FamilyCardMember::class);
    }

    /** @return HasMany<FamilyCardMember, $this> */
    public function currentMembers(): HasMany
    {
        return $this->members()->whereNull('left_on');
    }
}
