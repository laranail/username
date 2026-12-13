<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Api\Controllers;

use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Username\Api\Resources\AvailabilityResource;
use Simtabi\Laranail\Username\Api\Actions\CheckUsernameAvailability;
use Simtabi\Laranail\Username\Api\Requests\CheckAvailabilityRequest;

final class AvailabilityController
{
    public function __invoke(CheckAvailabilityRequest $request, CheckUsernameAvailability $check): AvailabilityResource
    {
        $user = $request->user();

        return new AvailabilityResource($check->handle($request->toData(), $user instanceof Authenticatable ? $user : null));
    }
}
