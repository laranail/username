<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Api\Data;

final readonly class SuggestionQuery
{
    public function __construct(
        public ?string $name,
        public ?string $email,
        public int $count,
    ) {}
}
