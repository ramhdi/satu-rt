<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Users\CreateUser;
use App\Actions\Users\DeactivateUser;
use App\Actions\Users\ReactivateUser;
use App\Actions\Users\ResetPassword;
use App\Actions\Users\TransferHead;
use App\Actions\Users\UpdateUser;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Account management (spec §3). Authorisation happens here, rules in App\Actions\Users.
 *
 * @tags Users
 */
class UserController extends Controller
{
    /**
     * List users
     *
     * Head: own account plus secretaries and treasurers. Superuser: everyone.
     * Filters: `role`, `is_active`, `search` (name or username).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $actor = $this->actor($request);
        Gate::authorize('viewAny', User::class);

        $users = User::query()
            ->when(! $actor->hasRole(UserRole::Superuser), fn (Builder $query) => $query->where(
                fn (Builder $inner) => $inner
                    ->whereKey($actor->getKey())
                    ->orWhereIn('role', [UserRole::Secretary->value, UserRole::Treasurer->value]),
            ))
            ->when($request->filled('role'), fn (Builder $query) => $query->where('role', $request->string('role')->toString()))
            ->when($request->filled('is_active'), fn (Builder $query) => $query->where('is_active', $request->boolean('is_active')))
            ->when($request->filled('search'), function (Builder $query) use ($request): void {
                $term = '%'.strtolower($request->string('search')->toString()).'%';
                $query->where(fn (Builder $inner) => $inner->whereRaw('lower(name) like ?', [$term])->orWhere('username', 'like', $term));
            })
            ->orderBy('name')
            ->paginate(min(max($request->integer('per_page', 50), 1), 100));

        return UserResource::collection($users);
    }

    /**
     * Create a user
     *
     * Head: secretary or treasurer. Superuser: any role (`head` only while there is no active head;
     * use transfer-head otherwise). The password is temporary: the person must change it at first login.
     */
    public function store(Request $request, CreateUser $create): JsonResponse
    {
        $role = UserRole::tryFrom($request->string('role')->toString());

        if ($role !== null) {
            Gate::authorize('create', [User::class, $role]);
        } else {
            Gate::authorize('viewAny', User::class); // an invalid role is a 422 from the Action
        }

        $user = $create->execute([
            ...$request->only(['name', 'username', 'password', 'role', 'email', 'phone']),
            'must_change_password' => true,
        ]);

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    /**
     * Update a user
     *
     * `name`, `email`, `phone`, `role`. The username never changes.
     */
    public function update(Request $request, User $user, UpdateUser $update): UserResource
    {
        Gate::authorize('update', $user);

        $role = UserRole::tryFrom($request->string('role')->toString());
        if ($role !== null && $role !== $user->role) {
            Gate::authorize('assignRole', [$user, $role]);
        }

        return new UserResource($update->execute($user, $request->only(['name', 'email', 'phone', 'role'])));
    }

    /**
     * Deactivate a user
     *
     * Logs them out of every device and web session. Never deletes; the username stays reserved.
     */
    public function deactivate(User $user, DeactivateUser $deactivate): UserResource
    {
        Gate::authorize('deactivate', $user);

        return new UserResource($deactivate->execute($user));
    }

    /**
     * Reactivate a user
     */
    public function reactivate(User $user, ReactivateUser $reactivate): UserResource
    {
        Gate::authorize('update', $user);

        return new UserResource($reactivate->execute($user));
    }

    /**
     * Reset a password
     *
     * Sets a temporary password (given as `password`, or generated), shown once in the response.
     * The user is logged out everywhere and must change it at next login.
     */
    public function resetPassword(Request $request, User $user, ResetPassword $reset): JsonResponse
    {
        Gate::authorize('resetPassword', $user);

        $password = $request->filled('password') ? $request->string('password')->toString() : null;

        return response()->json(['temporary_password' => $reset->execute($user, $password)])
            ->header('Cache-Control', 'no-store');
    }

    /**
     * Transfer the head role
     *
     * Hand the Ketua RT role to this user (an active secretary or treasurer). The outgoing head
     * becomes a secretary, or is deactivated with `deactivate_old`.
     */
    public function transferHead(Request $request, User $user, TransferHead $transfer): UserResource
    {
        Gate::authorize('transfer-head');

        return new UserResource($transfer->execute($user, $request->boolean('deactivate_old')));
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
