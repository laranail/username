<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Api\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Simtabi\Laranail\Username\Api\Support\GuestRules;
use Simtabi\Laranail\Username\Api\Data\SuggestionQuery;

final class SuggestUsernamesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name'  => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'max:255'],
            'count' => ['nullable', 'integer', 'min:1', 'max:10'],
            ...GuestRules::fromConfig(),
        ];
    }

    public function toData(): SuggestionQuery
    {
        $name = $this->input('name');
        $email = $this->input('email');

        return new SuggestionQuery(
            is_string($name) ? $name : null,
            is_string($email) ? $email : null,
            $this->integer('count', 5),
        );
    }
}
