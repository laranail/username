<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Api\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Username\UsernameManager;
use Simtabi\Laranail\Username\Api\Data\SuggestionQuery;
use Simtabi\Laranail\Username\Generation\GenerationInput;

final readonly class SuggestUsernames
{
    public function __construct(private UsernameManager $manager) {}

    /** @return list<string> */
    public function handle(SuggestionQuery $query, ?Authenticatable $asking = null): array
    {
        return $this->manager->suggest(new GenerationInput($query->name, $query->email), $query->count, for: $asking);
    }
}
