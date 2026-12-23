<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Residents\DeleteResident;
use App\Actions\Residents\RegisterResident;
use App\Actions\Residents\UpdateResident;
use App\Http\Controllers\Controller;
use App\Http\Resources\ResidentResource;
use App\Models\Person;
use App\Models\Resident;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * A person's relationship with this RT (spec §6.3).
 *
 * @tags Residents
 */
class ResidentController extends Controller
{
    use Concerns;

    /**
     * List residents
     *
     * Filters: `search` (name), `status`, `legal_address`, `living_arrangement`, `lives_here`,
     * `household_unit_id`, `age_min`, `age_max` (completed years today).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Resident::class);

        $today = now()->startOfDay();
        $residents = Resident::query()
            ->with(['person', 'householdUnit'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->filled('legal_address'), fn ($q) => $q->where('legal_address', $request->string('legal_address')->toString()))
            ->when($request->filled('living_arrangement'), fn ($q) => $q->where('living_arrangement', $request->string('living_arrangement')->toString()))
            ->when($request->filled('lives_here'), fn ($q) => $q->where('lives_here', $request->boolean('lives_here')))
            ->when($request->filled('household_unit_id'), fn ($q) => $q->where('household_unit_id', $request->string('household_unit_id')->toString()))
            ->when($request->filled('search'), fn ($q) => $q->whereHas('person', fn ($p) => $p->whereRaw('lower(full_name) like ?', ['%'.mb_strtolower($request->string('search')->toString()).'%'])))
            // Age n today = born on or before today - n years; "older than max" = born on or before today - (max+1) years.
            ->when($request->filled('age_min'), fn ($q) => $q->whereHas('person', fn ($p) => $p->whereDate('birth_date', '<=', $today->copy()->subYearsNoOverflow($request->integer('age_min'))->toDateString())))
            ->when($request->filled('age_max'), fn ($q) => $q->whereHas('person', fn ($p) => $p->whereDate('birth_date', '>', $today->copy()->subYearsNoOverflow($request->integer('age_max') + 1)->toDateString())))
            ->orderBy(Person::query()->select('full_name')->whereColumn('persons.id', 'residents.person_id')->limit(1))
            ->paginate($this->perPage($request));

        return ResidentResource::collection($residents);
    }

    /**
     * Register a resident
     *
     * Creates the resident with its first mutation (`initial`, `birth` or `move_in`) in one step.
     * Body: `person_id`, `resident{…}`, `mutation{…}`.
     */
    public function store(Request $request, RegisterResident $register): JsonResponse
    {
        Gate::authorize('create', Resident::class);

        $data = $request->validate([
            'person_id' => ['required', 'uuid', Rule::exists('persons', 'id')->whereNull('deleted_at')],
            'resident' => ['required', 'array'],
            'mutation' => ['required', 'array'],
        ]);

        $resident = $register->execute(Person::query()->whereKey($data['person_id'])->firstOrFail(), $data['resident'], $data['mutation'], $this->actor($request));

        return (new ResidentResource($resident->load(['person', 'householdUnit'])))->response()->setStatusCode(201);
    }

    /** Show a resident */
    public function show(Resident $resident): ResidentResource
    {
        Gate::authorize('view', $resident);

        return new ResidentResource($resident->load(['person', 'householdUnit']));
    }

    /**
     * Update a resident
     *
     * `status` and the house are derived from mutations and cannot be edited here.
     */
    public function update(Request $request, Resident $resident, UpdateResident $update): ResidentResource
    {
        Gate::authorize('update', $resident);

        return new ResidentResource($update->execute($resident, $request->all())->load(['person', 'householdUnit']));
    }

    /**
     * Delete a resident registered by mistake
     *
     * Needs a `reason` (kept in the audit log). Their mutations stop counting in reports.
     */
    public function destroy(Request $request, Resident $resident, DeleteResident $delete): JsonResponse
    {
        Gate::authorize('delete', $resident);
        $delete->execute($resident, $request->string('reason')->toString());

        return response()->json(null, 204);
    }
}
