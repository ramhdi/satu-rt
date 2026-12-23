<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DeviceResource;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * @tags Devices
 */
class DeviceController extends Controller
{
    /**
     * List devices
     *
     * Device tokens of the accounts the caller may manage (head: own, secretary and treasurer;
     * superuser: everyone). A secretary or treasurer is refused.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $actor = $request->user();
        assert($actor instanceof User);
        Gate::authorize('viewAny', User::class);

        $tokens = PersonalAccessToken::query()
            ->with('tokenable')
            ->where('tokenable_type', (new User)->getMorphClass())
            ->when($request->integer('user_id') > 0, fn ($query) => $query->where('tokenable_id', $request->integer('user_id')))
            ->orderByDesc('last_used_at')
            ->get()
            ->filter(fn (PersonalAccessToken $token): bool => $token->tokenable instanceof User
                && Gate::forUser($actor)->allows('manageDevices', $token->tokenable))
            ->values();

        return DeviceResource::collection($tokens);
    }

    /**
     * Revoke a device
     *
     * The device is logged out and wiped on its next contact with the server (it receives 401).
     */
    public function destroy(int $id): Response
    {
        $token = PersonalAccessToken::query()->with('tokenable')->findOrFail($id);
        $owner = $token->tokenable;

        abort_unless($owner instanceof User, 404);
        Gate::authorize('manageDevices', $owner);

        Audit::record('device_revoked', 'device revoked', $owner, ['device_name' => $token->name]);
        $token->delete();

        return response()->noContent();
    }
}
