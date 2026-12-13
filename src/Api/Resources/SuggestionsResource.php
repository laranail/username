<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Api\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property list<string> $resource */
final class SuggestionsResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['suggestions' => $this->resource];
    }
}
