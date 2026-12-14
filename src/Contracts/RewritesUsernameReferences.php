<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Contracts;

/**
 * Whatever in the application stores a handle as text and should follow a rename: `@mentions` in
 * posts, quoted names in comments, a search index. Register one with
 * `UsernameHooks::rewriteReferences()`; it runs after a rename is committed, queued by default.
 *
 * Handles are passed because a rewriter cannot work without them, unlike the events, which never
 * carry one. `$from` and `$to` are as stored, and differ in more than case: a change of case alone
 * never reaches a rewriter.
 */
interface RewritesUsernameReferences
{
    public function rewrite(string $userType, string $userId, string $from, string $to): void;
}
