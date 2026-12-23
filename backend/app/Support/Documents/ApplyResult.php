<?php

namespace App\Support\Documents;

use App\Models\FamilyCard;
use App\Models\Person;
use App\Models\PersonDocument;
use App\Models\Resident;
use App\Support\Warning;

/** What ApplyDocument saved. */
final readonly class ApplyResult
{
    /**
     * @param  list<Person>  $persons  in the order of the document
     * @param  list<PersonDocument>  $documents
     * @param  list<Resident>  $residents  newly registered
     * @param  list<Warning>  $warnings  problems that did not block the save
     */
    public function __construct(
        public array $persons,
        public array $documents,
        public ?FamilyCard $card,
        public array $residents,
        public array $warnings,
    ) {}
}
