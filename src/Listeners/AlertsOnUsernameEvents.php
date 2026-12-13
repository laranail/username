<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Listeners;

use Throwable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Database\Eloquent\Relations\Relation;
use Simtabi\Laranail\Username\Events\UsernameChanged;
use Simtabi\Laranail\Username\Contracts\UsernameHolder;
use Simtabi\Laranail\Username\Events\UsernameChangeRequired;
use Simtabi\Laranail\Username\Contracts\UsernameHistoryStore;
use Simtabi\Laranail\Username\Notifications\UsernameChangedNotification;
use Simtabi\Laranail\Username\Notifications\UsernameChangeRequiredNotification;

/**
 * Notifies the account holder. Registered only when `laranail.username.alerts.enabled` is true.
 *
 * The events carry ids and no handle, so this loads the account and reads both handles from it:
 * the current one from the column, the previous from the newest history row. Queued after commit,
 * so the account it loads is the one that was written. An account that is gone, or has no
 * `notify()`, is skipped without error, and a delivery failure is reported, not thrown: an alert
 * is never worth failing a job for.
 */
final class AlertsOnUsernameEvents implements ShouldQueue
{
    public bool $afterCommit = true;

    public function __construct(
        private readonly Repository $config,
        private readonly UsernameHistoryStore $history,
        private readonly ExceptionHandler $handler,
        private readonly Dispatcher $notifications,
    ) {}

    public function handleChanged(UsernameChanged $event): void
    {
        $origins = $this->config->get('laranail.username.alerts.origins', ['chosen', 'admin']);

        if (! is_array($origins) || ! in_array($event->origin, $origins, true)) {
            return;
        }

        $account = $this->account($event->userType, $event->userId);

        if (! $account instanceof UsernameHolder || ! $account instanceof Authenticatable || ! method_exists($account, 'routeNotificationFor')) {
            return;
        }

        $current = $account->getAttribute($account->usernameColumn());
        $previous = $this->history->releases($account, 1)[0] ?? null;

        $this->send($account, new UsernameChangedNotification(
            $previous?->username,
            is_string($current) ? $current : '',
            $event->origin,
            $event->changedAt,
            $this->channels(),
        ));
    }

    public function handleRequired(UsernameChangeRequired $event): void
    {
        $account = $this->account($event->userType, $event->userId);

        if ($account instanceof Model && method_exists($account, 'routeNotificationFor')) {
            $this->send($account, new UsernameChangeRequiredNotification($this->channels()));
        }
    }

    /**
     * A failed alert is reported and dropped. On a sync queue an exception here would otherwise
     * surface from `changeUsername()` itself, after the change was already committed.
     */
    private function send(Model $account, \Illuminate\Notifications\Notification $notification): void
    {
        try {
            $this->notifications->send($account, $notification);
        } catch (Throwable $error) {
            $this->handler->report($error);
        }
    }

    private function account(string $type, string $id): ?Model
    {
        $class = Relation::getMorphedModel($type) ?? $type;

        return is_subclass_of($class, Model::class) ? $class::query()->find($id) : null;
    }

    /** @return list<string> */
    private function channels(): array
    {
        $channels = $this->config->get('laranail.username.alerts.channels', ['mail', 'database']);

        return is_array($channels) ? array_values(array_filter($channels, is_string(...))) : ['mail', 'database'];
    }
}
