<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\AuthKit;

use Simtabi\Laranail\Username\Concerns\HasUsername;
use Simtabi\Laranail\Username\Events\UsernameChanged;
use Simtabi\Laranail\Username\Support\UsernameOrigin;
use Simtabi\Laranail\AuthKit\Events\UsernameChanged as AuthKitUsernameChanged;

/**
 * Re-announce authkit's `UsernameChanged` as this package's, so alerts and listeners written
 * against one event see changes made through authkit's profile action.
 *
 * Skipped for a model using `HasUsername`: its `updated` hook has already dispatched this
 * package's event for the same save, and announcing twice would alert the holder twice.
 *
 * Carries what authkit's event carries and nothing more: model class, identifier, the origin
 * (`chosen`, the only one authkit has) and the time. Neither event holds a handle.
 */
final class ForwardAuthKitUsernameChanged
{
    public function handle(AuthKitUsernameChanged $event): void
    {
        if (class_exists($event->userType) && in_array(HasUsername::class, class_uses_recursive($event->userType), true)) {
            return;
        }

        event(new UsernameChanged($event->userType, $event->userId, UsernameOrigin::Chosen->value, $event->changedAt));
    }
}
