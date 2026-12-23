<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Mutations\RecordMutation;
use App\Actions\Mutations\VoidMutation;
use App\Enums\MutationType;
use App\Http\Controllers\Controller;
use App\Http\Resources\MutationResource;
use App\Models\Mutation;
use App\Models\Resident;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Population events (spec §6.3). Append-only: a mistake is voided, never edited.
 *
 * @tags Mutations
 */
class MutationController extends Controller
{
    use Concerns;

    /**
     * List mutations
     *
     * Filters: `resident_id`, `type`, `from` and `to` (dates, inclusive), `voided=1` to include voided ones
     * (hidden by default). Newest first.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Mutation::class);

        $request->validate([
            'resident_id' => ['nullable', 'uuid'],
            'type' => ['nullable', Rule::enum(MutationType::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'voided' => ['nullable', 'boolean'],
        ]);

        $mutations = Mutation::query()
            ->with('resident.person')
            ->when(! $request->boolean('voided'), fn ($q) => $q->whereNull('voided_at'))
            ->when($request->filled('resident_id'), fn ($q) => $q->where('resident_id', $request->string('resident_id')->toString()))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')->toString()))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('occurred_on', '>=', $request->string('from')->toString()))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('occurred_on', '<=', $request->string('to')->toString()))
            ->orderByDesc('occurred_on')->orderByDesc('sync_revision')
            ->paginate($this->perPage($request));

        return MutationResource::collection($mutations);
    }

    /**
     * Record a mutation
     *
     * Body: `resident_id`, `type`, `occurred_on`, `to_household_unit_id`, `external_address`, `notes`.
     * An impossible entry (for instance a move-out of someone deceased) is a 422.
     */
    public function store(Request $request, RecordMutation $record): JsonResponse
    {
        Gate::authorize('create', Mutation::class);

        $data = $request->validate(['resident_id' => ['required', 'uuid', Rule::exists('residents', 'id')->whereNull('deleted_at')]]);
        $mutation = $record->execute(Resident::query()->whereKey($data['resident_id'])->firstOrFail(), $request->all(), $this->actor($request));

        return (new MutationResource($mutation->load('resident.person')))->response()->setStatusCode(201);
    }

    /** Show a mutation */
    public function show(Mutation $mutation): MutationResource
    {
        Gate::authorize('view', $mutation);

        return new MutationResource($mutation->load('resident.person'));
    }

    /**
     * Void a mutation
     *
     * Head and superuser. Needs a `reason`. Refused when a later mutation depends on this one.
     */
    public function void(Request $request, Mutation $mutation, VoidMutation $void): MutationResource
    {
        Gate::authorize('void', $mutation);

        return new MutationResource($void->execute($mutation, $request->string('reason')->toString(), $this->actor($request))->load('resident.person'));
    }
}
