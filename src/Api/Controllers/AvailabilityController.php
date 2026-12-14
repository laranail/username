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
        $started = hrtime(true);
        $user = $request->user();

        $result = $check->handle($request->toData(), $user instanceof Authenticatable ? $user : null, $request->suggestions());

        // Taken, reserved and lookalike answers cost different numbers of queries, so an answer's
        // speed can tell them apart even though its body cannot. Padding to a floor hides the
        // difference, at the price of holding the worker, which is why it is off by default.
        $floor = config('laranail.username.api.min_response_ms', 0);

        // Capped, so a typo cannot hold a worker for minutes.
        if (is_int($floor) && $floor > 0) {
            $floor = min($floor, 5000);
            $remaining = ($floor * 1_000_000 - (hrtime(true) - $started)) / 1000;

            if ($remaining > 0) {
                usleep((int) $remaining);
            }
        }

        return new AvailabilityResource($result);
    }
}
