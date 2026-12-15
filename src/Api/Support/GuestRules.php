<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Api\Support;

/**
 * Extra validation rules for the guest routes, read from `api.guest_rules`.
 *
 * The guest routes answer "is this handle free", which is an enumeration oracle. A throttle bounds
 * the rate; a challenge such as a CAPTCHA bounds who can ask. The package does not depend on any
 * challenge provider: the application names the rules, for example
 * `['captcha' => ['laranail_captcha']]` with laranail/captcha installed, and they run beside the
 * built-in rules. The built-in keys cannot be replaced from config.
 */
final class GuestRules
{
    private const RESERVED = ['username', 'suggest', 'name', 'email', 'count'];

    /** @return array<string, mixed> */
    public static function fromConfig(): array
    {
        $configured = config('laranail.username.api.guest_rules', []);

        if (! is_array($configured)) {
            return [];
        }

        $rules = [];

        foreach ($configured as $field => $rule) {
            if (is_string($field) && ! in_array($field, self::RESERVED, true)) {
                $rules[$field] = $rule;
            }
        }

        return $rules;
    }
}
