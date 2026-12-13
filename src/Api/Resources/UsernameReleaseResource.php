<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Api\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Simtabi\Laranail\Username\Support\UsernameRelease;

/** @property UsernameRelease $resource */
final class UsernameReleaseResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'username'    => $this->resource->username,
            'set_at'      => $this->resource->setAt?->toIso8601String(),
            'released_at' => $this->resource->releasedAt->toIso8601String(),
            'origin'      => $this->resource->origin?->value,
        ];
    }
}
