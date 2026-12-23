<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Units\DeleteHouseholdUnit;
use App\Actions\Units\SaveHouseholdUnit;
use App\Enums\ResidentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\HouseholdUnitResource;
use App\Models\HouseholdUnit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Dwellings (spec §6.3).
 *
 * @tags Household units
 */
class HouseholdUnitController extends Controller
{
    use Concerns;

    /**
     * List household units
     *
     * `search` matches address, label and owner. `vacant=1` lists units without active residents.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', HouseholdUnit::class);

        $units = HouseholdUnit::query()
            ->withCount(['residents' => fn ($q) => $q->where('status', ResidentStatus::Active->value)])
            ->when($request->filled('search'), function ($query) use ($request): void {
                $term = '%'.mb_strtolower($request->string('search')->toString()).'%';
                $query->where(fn ($q) => $q->whereRaw('lower(address) like ?', [$term])->orWhereRaw('lower(label) like ?', [$term])->orWhereRaw('lower(owner_name) like ?', [$term]));
            })
            ->when($request->boolean('vacant'), fn ($query) => $query->whereDoesntHave('residents', fn ($q) => $q->where('status', ResidentStatus::Active->value)))
            ->orderByRaw('lower(coalesce(label, address))')
            ->paginate($this->perPage($request));

        return HouseholdUnitResource::collection($units);
    }

    /**
     * Create a household unit
     *
     * A duplicate address + label saves and returns the `duplicate_unit` warning.
     */
    public function store(Request $request, SaveHouseholdUnit $save): JsonResponse
    {
        Gate::authorize('create', HouseholdUnit::class);

        $result = $save->execute($request->all());

        return $this->saved(new HouseholdUnitResource($result->model), $result, 201);
    }

    /** Show a household unit */
    public function show(HouseholdUnit $householdUnit): HouseholdUnitResource
    {
        Gate::authorize('view', $householdUnit);

        return new HouseholdUnitResource($householdUnit->loadCount(['residents' => fn ($q) => $q->where('status', ResidentStatus::Active->value)]));
    }

    /** Update a household unit */
    public function update(Request $request, HouseholdUnit $householdUnit, SaveHouseholdUnit $save): JsonResponse
    {
        Gate::authorize('update', $householdUnit);

        $result = $save->execute($request->all(), $householdUnit);

        return $this->saved(new HouseholdUnitResource($result->model), $result);
    }

    /**
     * Delete a household unit
     *
     * Tombstones a unit entered by mistake. Refused while someone lives there.
     */
    public function destroy(HouseholdUnit $householdUnit, DeleteHouseholdUnit $delete): JsonResponse
    {
        Gate::authorize('delete', $householdUnit);
        $delete->execute($householdUnit);

        return response()->json(null, 204);
    }
}
