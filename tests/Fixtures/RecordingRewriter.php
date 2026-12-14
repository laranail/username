<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Tests\Fixtures;

use Simtabi\Laranail\Username\Contracts\RewritesUsernameReferences;

final class RecordingRewriter implements RewritesUsernameReferences
{
    /** @var list<array{string, string}> */
    public static array $calls = [];

    public function rewrite(string $userType, string $userId, string $from, string $to): void
    {
        self::$calls[] = [$from, $to];
    }
}
