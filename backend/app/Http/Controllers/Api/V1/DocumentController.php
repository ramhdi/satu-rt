<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Documents\ApplyDocument;
use App\Actions\Documents\ReviewDocument;
use App\Enums\ResidentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\FamilyCardResource;
use App\Http\Resources\PersonResource;
use App\Http\Resources\ResidentResource;
use App\Models\Person;
use App\Models\Resident;
use App\Support\Documents\DocumentChecklist;
use App\Support\Warning;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Scans and the document checklist (spec §6.4, §7).
 *
 * @tags Documents
 */
class DocumentController extends Controller
{
    use Concerns;

    /**
     * Review a document
     *
     * Writes nothing. Returns who each person matches, the fields that differ with their default
     * (`new` / `keep` / null = the user must choose), the card, and KK members who are no longer listed.
     * The body is described in spec §6.4 ("Implementation").
     */
    public function review(Request $request, ReviewDocument $review): JsonResponse
    {
        Gate::authorize('create', Person::class);

        return response()->json(['data' => $review->execute($request->all())]);
    }

    /**
     * Apply a reviewed document
     *
     * One transaction: people, card, memberships, residents, mutations and `person_documents`.
     * Refused (422, errors keyed by position such as `members.2.choices.occupation`) until every
     * decision the review asked for is in the body.
     */
    public function apply(Request $request, ApplyDocument $apply): JsonResponse
    {
        Gate::authorize('create', Person::class);

        $result = $apply->execute($request->all(), $this->actor($request));

        return response()->json([
            'data' => [
                'persons' => PersonResource::collection($result->persons)->resolve(),
                'family_card' => $result->card === null ? null : (new FamilyCardResource($result->card))->resolve(),
                'residents' => ResidentResource::collection($result->residents)->resolve(),
                'document_ids' => array_map(fn ($d) => $d->id, $result->documents),
            ],
            'warnings' => array_map(fn (Warning $w): array => $w->toArray(), $result->warnings),
        ], 201);
    }

    /**
     * Document checklist
     *
     * Without `key`: the count for each of `kk_missing`, `ktp_missing`, `kia_missing`, `turning_17`.
     * With `key`: the active residents on that list.
     */
    public function checklist(Request $request): JsonResponse|AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Resident::class);

        if (! $request->filled('key')) {
            return response()->json(['data' => DocumentChecklist::counts()]);
        }

        $request->validate(['key' => [Rule::in(DocumentChecklist::KEYS)]]);

        return ResidentResource::collection(
            DocumentChecklist::residents($request->string('key')->toString())
                ->where('status', ResidentStatus::Active->value)
                ->with(['person', 'householdUnit'])
                ->orderBy(Person::query()->select('full_name')->whereColumn('persons.id', 'residents.person_id')->limit(1))
                ->paginate($this->perPage($request)),
        );
    }
}
