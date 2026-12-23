<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Support\SaveResult;
use App\Models\User;
use App\Support\Warning;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Helpers shared by the record controllers. */
trait Concerns
{
    protected function actor(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }

    protected function perPage(Request $request): int
    {
        return min(max($request->integer('per_page', 50), 1), 100);
    }

    /**
     * A saved record plus the warnings that did not block the save (spec §6.5).
     *
     * @param  SaveResult<*>  $result
     */
    protected function saved(JsonResource $resource, SaveResult $result, int $status = 200): JsonResponse
    {
        return $resource->additional(['warnings' => array_map(fn (Warning $w): array => $w->toArray(), $result->warnings)])
            ->response()->setStatusCode($status);
    }
}
