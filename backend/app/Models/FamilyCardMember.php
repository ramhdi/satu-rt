<?php

namespace App\Models;

use App\Enums\FamilyRelationship;
use App\Enums\LeaveReason;
use App\Models\Concerns\Syncable;
use Database\Factories\FamilyCardMemberFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A person's membership of a KK; the family role belongs here, not on the person (spec §6.2). */
class FamilyCardMember extends Model
{
    /** @use HasFactory<FamilyCardMemberFactory> */
    use HasFactory;

    use Syncable;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'relationship' => FamilyRelationship::class,
            'leave_reason' => LeaveReason::class,
            'sequence' => 'integer',
            'joined_on' => 'date:Y-m-d',
            'left_on' => 'date:Y-m-d',
        ];
    }

    /** @return BelongsTo<FamilyCard, $this> */
    public function familyCard(): BelongsTo
    {
        return $this->belongsTo(FamilyCard::class);
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function isCurrent(): bool
    {
        return $this->left_on === null;
    }
}
