<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\FamilyCards\AddFamilyCardMember;
use App\Actions\FamilyCards\DeleteFamilyCard;
use App\Actions\FamilyCards\SaveFamilyCard;
use App\Actions\Mutations\MoveFamily;
use App\Http\Controllers\Controller;
use App\Http\Resources\FamilyCardMemberResource;
use App\Http\Resources\FamilyCardResource;
use App\Http\Resources\MutationResource;
use App\Models\FamilyCard;
use App\Models\FamilyCardMember;
use App\Models\Mutation;
use App\Models\Person;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Kartu Keluarga (spec §6.2).
 *
 * @tags Family cards
 */
class FamilyCardController extends Controller
{
    use Concerns;

    /**
     * List family cards
     *
     * `number` is an exact filter, `search` matches the head's name.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', FamilyCard::class);

        $cards = FamilyCard::query()
            ->when($request->filled('number'), fn ($q) => $q->where('family_card_number', $request->string('number')->toString()))
            ->when($request->filled('search'), fn ($q) => $q->whereRaw('lower(head_name) like ?', ['%'.mb_strtolower($request->string('search')->toString()).'%']))
            ->orderByRaw('lower(head_name)')
            ->paginate($this->perPage($request));

        return FamilyCardResource::collection($cards);
    }

    /** Create a family card. A number that already exists is a 422 naming the existing card in `existing`. */
    public function store(Request $request, SaveFamilyCard $save): JsonResponse
    {
        Gate::authorize('create', FamilyCard::class);
        $result = $save->execute($request->all());

        return $this->saved(new FamilyCardResource($result->model), $result, 201);
    }

    /** Show a family card with its current members */
    public function show(FamilyCard $familyCard): FamilyCardResource
    {
        Gate::authorize('view', $familyCard);

        return new FamilyCardResource($familyCard->load(['members' => fn ($q) => $q->whereNull('left_on')->orderByRaw('sequence nulls last')->with('person')]));
    }

    /** Update a family card header */
    public function update(Request $request, FamilyCard $familyCard, SaveFamilyCard $save): JsonResponse
    {
        Gate::authorize('update', $familyCard);
        $result = $save->execute($request->all(), $familyCard);

        return $this->saved(new FamilyCardResource($result->model), $result);
    }

    /** Delete a family card entered by mistake (with its memberships); refused once a KK document refers to it */
    public function destroy(FamilyCard $familyCard, DeleteFamilyCard $delete): JsonResponse
    {
        Gate::authorize('delete', $familyCard);
        $delete->execute($familyCard);

        return response()->json(null, 204);
    }

    /**
     * List members
     *
     * Current members by default; `history=1` includes people who left.
     */
    public function members(Request $request, FamilyCard $familyCard): AnonymousResourceCollection
    {
        Gate::authorize('view', $familyCard);

        return FamilyCardMemberResource::collection(
            $familyCard->members()->when(! $request->boolean('history'), fn ($q) => $q->whereNull('left_on'))
                ->with('person')->orderByRaw('sequence nulls last')->orderBy('id')->get(),
        );
    }

    /** Add a person to this card (one current card per person; one head per card) */
    public function addMember(Request $request, FamilyCard $familyCard, AddFamilyCardMember $add): JsonResponse
    {
        Gate::authorize('create', FamilyCardMember::class);

        $data = $request->validate(['person_id' => ['required', 'uuid', Rule::exists('persons', 'id')->whereNull('deleted_at')]]);
        $member = $add->execute($familyCard, Person::query()->whereKey($data['person_id'])->firstOrFail(), $request->only(['relationship', 'sequence', 'joined_on']));

        return (new FamilyCardMemberResource($member->load('person')))->response()->setStatusCode(201);
    }

    /**
     * Move a whole family
     *
     * One mutation per resident member, all or nothing. `type` is `move_within`, `move_out` or `move_in`;
     * `resident_ids` limits it to some members. Members who are not residents or not in the right state
     * are listed in `skipped`.
     */
    public function move(Request $request, FamilyCard $familyCard, MoveFamily $move): JsonResponse
    {
        Gate::authorize('create', Mutation::class);

        $request->validate(['resident_ids' => ['sometimes', 'array'], 'resident_ids.*' => ['uuid']]);
        $result = $move->execute($familyCard, $request->all(), $this->actor($request), $request->input('resident_ids'));

        return response()->json([
            'data' => MutationResource::collection($result['mutations'])->resolve(),
            'skipped' => $result['skipped'],
        ], 201);
    }
}
