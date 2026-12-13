<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Policies;

use Simtabi\Laranail\Username\Support\Violation;

/**
 * What a username may be made of, and how its separators may sit. Letters and digits are always
 * allowed; the separators are the configured characters. ASCII only unless `unicode` is on, because
 * a handle in mixed scripts is the usual lookalike-impersonation route.
 */
final readonly class CharactersPolicy implements UsernamePolicy
{
    public function __construct(
        public string $separators = '._-',
        public bool $startWithLetter = true,
        public bool $allowNumericOnly = false,
        public bool $unicode = false,
    ) {}

    public function check(string $username): array
    {
        $violations = [];
        $quoted = preg_quote($this->separators, '/');
        $alnum = $this->unicode ? '\p{L}\p{N}' : 'A-Za-z0-9';
        $flags = $this->unicode ? 'u' : '';

        if (preg_match("/[^{$alnum}{$quoted}]/{$flags}", $username) === 1) {
            $violations[] = new Violation('invalid_characters');
        }

        if ($this->separators !== '') {
            if (preg_match("/^[{$quoted}]/{$flags}", $username) === 1) {
                $violations[] = new Violation('starts_with_separator');
            }

            if (preg_match("/[{$quoted}]\$/{$flags}", $username) === 1) {
                $violations[] = new Violation('ends_with_separator');
            }

            if (preg_match("/[{$quoted}]{2,}/{$flags}", $username) === 1) {
                $violations[] = new Violation('consecutive_separators');
            }
        }

        $letter = $this->unicode ? '\p{L}' : 'A-Za-z';

        if ($this->startWithLetter && $username !== '' && preg_match("/^[{$letter}]/{$flags}", $username) !== 1
            && ! in_array('starts_with_separator', array_column($violations, 'code'), true)) {
            $violations[] = new Violation('must_start_with_letter');
        }

        if (! $this->allowNumericOnly && $username !== '' && preg_match('/^\d+$/', $username) === 1) {
            $violations[] = new Violation('numeric_only');
        }

        return $violations;
    }
}
