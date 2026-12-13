<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Api\Actions;

use Illuminate\Validation\ValidationException;
use Illuminate\Contracts\Translation\Translator;
use Simtabi\Laranail\Username\Support\UsernameOrigin;
use Simtabi\Laranail\Username\Contracts\UsernameHolder;
use Simtabi\Laranail\Username\Exceptions\UsernameChangeRefused;

/**
 * A holder-chosen change through the API. The request already validated policies and availability;
 * this turns a refusal that only the write can detect (the cooldown, or a race for the handle)
 * into the same 422 shape the validator produces.
 */
final readonly class ChangeAccountUsername
{
    public function __construct(private Translator $translator) {}

    /** @throws ValidationException */
    public function handle(UsernameHolder $account, string $username): void
    {
        try {
            $account->changeUsername($username, UsernameOrigin::Chosen);
        } catch (UsernameChangeRefused $refusal) {
            throw ValidationException::withMessages(['username' => [$this->message($refusal)]]);
        }
    }

    private function message(UsernameChangeRefused $refusal): string
    {
        return $refusal->allowedAt !== null
            ? $this->translator->get('laranail/username::messages.too_soon', ['attribute' => 'username', 'date' => $refusal->allowedAt->toIso8601String()])
            : $this->translator->get('laranail/username::messages.reserved', ['attribute' => 'username']);
    }
}
