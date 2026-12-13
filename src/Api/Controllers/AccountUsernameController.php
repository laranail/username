<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Api\Controllers;

use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Model;
use Simtabi\Laranail\Username\Contracts\UsernameHolder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Simtabi\Laranail\Username\Api\Actions\ChangeAccountUsername;
use Simtabi\Laranail\Username\Api\Requests\ChangeUsernameRequest;
use Simtabi\Laranail\Username\Api\Resources\AccountUsernameResource;
use Simtabi\Laranail\Username\Api\Resources\UsernameReleaseResource;

/** The signed-in account's own username: read it, change it, read its history. Nobody else's. */
final class AccountUsernameController
{
    public function show(Request $request): AccountUsernameResource
    {
        return new AccountUsernameResource($this->holder($request));
    }

    public function update(ChangeUsernameRequest $request, ChangeAccountUsername $change): AccountUsernameResource
    {
        $holder = $this->holder($request);

        $change->handle($holder, $request->toData());

        return new AccountUsernameResource($holder->refresh());
    }

    public function history(Request $request): AnonymousResourceCollection
    {
        return UsernameReleaseResource::collection($this->holder($request)->previousUsernames(20));
    }

    private function holder(Request $request): UsernameHolder&Model
    {
        $user = $request->user();

        if (! $user instanceof UsernameHolder || ! $user instanceof Model) {
            abort(403);
        }

        return $user;
    }
}
