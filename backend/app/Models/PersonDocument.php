<?php

namespace App\Models;

use App\Enums\DocumentType;
use App\Models\Concerns\Syncable;
use Database\Factories\PersonDocumentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only record that a KTP/KK/KIA was received. No image, no copy of the data (spec §6.2). */
class PersonDocument extends Model
{
    /** @use HasFactory<PersonDocumentFactory> */
    use HasFactory;

    use Syncable;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class,
            'issued_on' => 'date:Y-m-d',
            'received_on' => 'date:Y-m-d',
        ];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<FamilyCard, $this> */
    public function familyCard(): BelongsTo
    {
        return $this->belongsTo(FamilyCard::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
