<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Api\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class CheckAvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['username' => ['required', 'string', 'max:255']];
    }

    public function toData(): string
    {
        return $this->string('username')->toString();
    }
}
