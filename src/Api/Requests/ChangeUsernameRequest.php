<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Api\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Simtabi\Laranail\Username\UsernameManager;
use Illuminate\Contracts\Validation\ValidationRule;
use Simtabi\Laranail\Username\Contracts\UsernameHolder;
use Simtabi\Laranail\Username\Rules\UsernameIsAvailable;
use Simtabi\Laranail\Username\Rules\UsernameMatchesProfile;
use Simtabi\Laranail\Username\Availability\UsernameAvailability;

final class ChangeUsernameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof UsernameHolder;
    }

    /** @return array<string, list<string|ValidationRule>> */
    public function rules(UsernameManager $manager, UsernameAvailability $availability): array
    {
        $user = $this->user();
        $profile = $user instanceof UsernameHolder ? $user->usernameProfile() : null;

        return [
            'username' => [
                'required',
                'string',
                new UsernameMatchesProfile($manager, $profile, $user),
                new UsernameIsAvailable($availability, $user),
            ],
        ];
    }

    public function toData(): string
    {
        return $this->string('username')->toString();
    }
}
