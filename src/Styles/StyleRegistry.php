<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Styles;

use InvalidArgumentException;

/** Generation styles by name. The four shipped ones are registered by the provider; `extend` adds more. */
final class StyleRegistry
{
    /** @var array<string, UsernameStyle> */
    private array $styles = [];

    public function extend(string $name, UsernameStyle $style): void
    {
        $this->styles[$name] = $style;
    }

    public function get(string $name): UsernameStyle
    {
        return $this->styles[$name] ?? throw new InvalidArgumentException("There is no username style named [{$name}].");
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->styles);
    }
}
