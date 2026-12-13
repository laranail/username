<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Api\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Username\UsernameManager;
use Illuminate\Contracts\Translation\Translator;
use Simtabi\Laranail\Username\Support\Violation;
use Simtabi\Laranail\Username\Api\Data\AvailabilityResult;

final readonly class CheckUsernameAvailability
{
    public function __construct(
        private UsernameManager $manager,
        private Translator $translator,
    ) {}

    public function handle(string $username, ?Authenticatable $asking = null): AvailabilityResult
    {
        $check = $this->manager->check($username, $asking);

        return new AvailabilityResult(
            $check->normalised,
            $check->passes(),
            array_map(fn (Violation $violation): array => [
                'code'    => $violation->code,
                'message' => $this->translator->get($violation->key(), ['attribute' => 'username', ...$violation->replace]),
            ], $check->violations),
        );
    }
}
