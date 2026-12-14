<?php

declare(strict_types=1);

/*
 * Namespaced `laranail/username::`, so publishing lands in lang/vendor/laranail/username. No message
 * says WHICH account released a handle: the rule answers "unavailable", never "taken by".
 */
return [
    'reserved'        => 'The :attribute is not available right now. Choose another.',
    'too_soon'        => 'The :attribute can be changed again :date.',
    'unavailable'     => 'The :attribute could not be checked against released usernames. Try again shortly.',
    'available'       => 'That username is available.',
    'not_available'   => 'That username is not available.',
    'try'             => 'Try:',
    'change_required' => 'Choose a new username before continuing.',
];
