<?php

declare(strict_types=1);

/*
 * Namespaced `laranail/username-history::`, so publishing lands in
 * lang/vendor/laranail-username-history. No message says WHICH account released a handle: the rule
 * is not an oracle for who used to be who.
 */
return [
    'reserved'        => 'The :attribute is not available right now. Choose another.',
    'too_soon'        => 'The :attribute can be changed again :date.',
    'unavailable'     => 'The :attribute could not be checked against released usernames. Try again shortly.',
    'change_required' => 'Choose a new username before continuing.',
];
