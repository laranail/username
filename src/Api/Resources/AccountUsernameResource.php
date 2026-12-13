<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Api\Resources;

use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use Simtabi\Laranail\Username\Contracts\UsernameHolder;

/** @property UsernameHolder&Model $resource */
final class AccountUsernameResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $snapshot = $this->resource->usernameSnapshot();

        return [
            'username'          => $this->resource->getAttribute($this->resource->usernameColumn()),
            'set_at'            => $snapshot->setAt?->toIso8601String(),
            'origin'            => $snapshot->origin?->value,
            'change_allowed_at' => $snapshot->changeAllowedAt?->toIso8601String(),
            'change_required'   => $snapshot->changeRequired(),
        ];
    }
}
