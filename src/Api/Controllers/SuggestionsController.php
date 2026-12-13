<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Api\Controllers;

use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Username\Api\Actions\SuggestUsernames;
use Simtabi\Laranail\Username\Api\Resources\SuggestionsResource;
use Simtabi\Laranail\Username\Api\Requests\SuggestUsernamesRequest;

final class SuggestionsController
{
    public function __invoke(SuggestUsernamesRequest $request, SuggestUsernames $suggest): SuggestionsResource
    {
        $user = $request->user();

        return new SuggestionsResource($suggest->handle($request->toData(), $user instanceof Authenticatable ? $user : null));
    }
}
