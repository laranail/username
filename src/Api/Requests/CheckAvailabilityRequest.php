<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Api\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Simtabi\Laranail\Username\Api\Support\GuestRules;

final class CheckAvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:255'],
            // How many free alternatives to return when the handle is not available. 0 returns none.
            'suggest' => ['nullable', 'integer', 'min:0', 'max:5'],
            ...GuestRules::fromConfig(),
        ];
    }

    public function suggestions(): int
    {
        return $this->integer('suggest', 0);
    }

    public function toData(): string
    {
        return $this->string('username')->toString();
    }
}
