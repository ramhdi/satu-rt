<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * @tags Users
 */
class UserDirectoryController extends Controller
{
    /**
     * User directory
     *
     * Minimal list (id and name only, inactive users included) so offline screens can show
     * "recorded by". Never contains usernames, roles or anything sensitive. Also part of sync pull.
     */
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'data' => User::query()->orderBy('id')->get(['id', 'name'])
                ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])
                ->all(),
        ]);
    }
}
