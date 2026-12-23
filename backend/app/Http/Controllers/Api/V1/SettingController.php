<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Settings\UpdateSettings;
use App\Http\Controllers\Controller;
use App\Http\Resources\SettingResource;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * RT identity (spec §6.3).
 *
 * @tags Settings
 */
class SettingController extends Controller
{
    /** Show the RT settings */
    public function show(): SettingResource
    {
        Gate::authorize('view', Setting::current());

        return new SettingResource(Setting::current());
    }

    /** Update the RT settings (head, superuser). The go-live date is frozen once a mutation exists. */
    public function update(Request $request, UpdateSettings $update): SettingResource
    {
        Gate::authorize('update', Setting::current());

        return new SettingResource($update->execute($request->all()));
    }
}
