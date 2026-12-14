<?php

declare(strict_types=1);

// One line per violation code. None names a configured term, reserved name or pattern.
return [
    'length_min'             => 'The :attribute must be at least :min characters.',
    'length_max'             => 'The :attribute may not be longer than :max characters.',
    'invalid_characters'     => 'The :attribute contains characters that are not allowed.',
    'starts_with_separator'  => 'The :attribute cannot start with a separator.',
    'ends_with_separator'    => 'The :attribute cannot end with a separator.',
    'consecutive_separators' => 'The :attribute cannot have two separators in a row.',
    'must_start_with_letter' => 'The :attribute must start with a letter.',
    'numeric_only'           => 'The :attribute cannot be only numbers.',
    'invalid_encoding'       => 'The :attribute is not valid text.',
    'invisible_characters'   => 'The :attribute contains characters that cannot be seen.',
    'not_normalised'         => 'The :attribute uses characters that have a plainer equivalent.',
    'mixed_scripts'          => 'The :attribute mixes letters from different alphabets.',
    'reserved_word'          => 'That :attribute is reserved.',
    'blocked_term'           => 'That :attribute is not allowed.',
    'forbidden_pattern'      => 'That :attribute is not allowed.',
];
