<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Persons\DeletePerson;
use App\Actions\Persons\MergePersons;
use App\Actions\Persons\SavePerson;
use App\Http\Controllers\Controller;
use App\Http\Resources\PersonResource;
use App\Models\Person;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Facts printed on KTP/KK/KIA (spec §6.2).
 *
 * @tags Persons
 */
class PersonController extends Controller
{
    use Concerns;

    /**
     * List persons
     *
     * `search` matches the name; `nik` is an exact filter (the NIK is never part of a path).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Person::class);

        $persons = Person::query()
            ->when($request->filled('search'), fn ($q) => $q->whereRaw('lower(full_name) like ?', ['%'.mb_strtolower($request->string('search')->toString()).'%']))
            ->when($request->filled('nik'), fn ($q) => $q->where('nik', $request->string('nik')->toString()))
            ->orderByRaw('lower(full_name)')
            ->paginate($this->perPage($request));

        return PersonResource::collection($persons);
    }

    /**
     * Create a person
     *
     * Typed fields are recorded as manual (no document date). A NIK that already exists is a 422 that
     * names the existing person in `existing`. Inconsistencies come back as `warnings`.
     */
    public function store(Request $request, SavePerson $save): JsonResponse
    {
        Gate::authorize('create', Person::class);
        $result = $save->execute($request->all());

        return $this->saved(new PersonResource($result->model), $result, 201);
    }

    /** Show a person with resident, current KK membership and recorded documents */
    public function show(Person $person): PersonResource
    {
        Gate::authorize('view', $person);

        return new PersonResource($person->load(['resident', 'currentMembership', 'documents']));
    }

    /** Update a person */
    public function update(Request $request, Person $person, SavePerson $save): JsonResponse
    {
        Gate::authorize('update', $person);
        $result = $save->execute($request->all(), $person);

        return $this->saved(new PersonResource($result->model), $result);
    }

    /**
     * Delete a person
     *
     * Only a person entered by mistake: refused while resident, on a KK or with documents.
     */
    public function destroy(Person $person, DeletePerson $delete): JsonResponse
    {
        Gate::authorize('delete', $person);
        $delete->execute($person);

        return response()->json(null, 204);
    }

    /**
     * Merge a duplicate into this person
     *
     * The person in the path is kept. `take` lists fields whose value comes from the duplicate even
     * when the kept person has one (a corrected NIK). Head and superuser only.
     */
    public function merge(Request $request, Person $person, MergePersons $merge): PersonResource
    {
        Gate::authorize('merge', Person::class);

        $data = $request->validate([
            'duplicate_id' => ['required', 'uuid', Rule::exists('persons', 'id')->whereNull('deleted_at')],
            'take' => ['sometimes', 'array'],
            'take.*' => ['string'],
        ]);

        $duplicate = Person::query()->whereKey($data['duplicate_id'])->firstOrFail();

        return new PersonResource($merge->execute($person, $duplicate, $data['take'] ?? []));
    }
}
