<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Api\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Simtabi\Laranail\Username\Api\Data\AvailabilityResult;

/** @property AvailabilityResult $resource */
final class AvailabilityResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'username'    => $this->resource->username,
            'available'   => $this->resource->available,
            'violations'  => $this->resource->violations,
            'suggestions' => $this->when($this->resource->suggestions !== null, $this->resource->suggestions),
        ];
    }
}
