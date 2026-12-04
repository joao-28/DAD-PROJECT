<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePlatformSettingRequest;
use App\Http\Resources\PlatformSettingResource;
use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Gate;

class PlatformSettingController extends Controller
{
    public function show()
    {
        Gate::authorize('viewAny', PlatformSetting::class);

        return (new PlatformSettingResource(PlatformSetting::current()))
            ->response()
            ->setStatusCode(200);
    }

    public function update(UpdatePlatformSettingRequest $request)
    {
        Gate::authorize('update', PlatformSetting::class);

        $settings = PlatformSetting::current();
        $settings->update($request->validated());

        return new PlatformSettingResource($settings->fresh());
    }
}
