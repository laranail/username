<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Simtabi\Laranail\Username\Tests\Fixtures\User;
use Simtabi\Laranail\Username\Support\UsernameOrigin;
use Simtabi\Laranail\Username\Notifications\UsernameChangedNotification;
use Simtabi\Laranail\Username\Notifications\UsernameChangeRequiredNotification;

beforeEach(function (): void {
    config()->set('laranail.username.reserve_days', 0);
    config()->set('laranail.username.alerts.channels', ['database']);
    Notification::fake();
});

it('tells the holder both handles after a chosen change', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    $user->changeUsername('kofi');

    Notification::assertSentTo($user, UsernameChangedNotification::class, fn (UsernameChangedNotification $alert): bool => $alert->from === 'ama'
        && $alert->to === 'kofi'
        && $alert->origin === 'chosen');
});

it('alerts an admin rename, which the holder most needs to hear about', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    $user->changeUsername('kofi', UsernameOrigin::Admin);

    Notification::assertSentTo($user, UsernameChangedNotification::class, fn (UsernameChangedNotification $alert): bool => $alert->origin === 'admin');
});

it('does not alert for an origin outside the configured list', function (): void {
    config()->set('laranail.username.alerts.origins', ['admin']);
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    $user->changeUsername('kofi');

    Notification::assertNothingSent();
});

it('does not alert for the first username', function (): void {
    User::create(['email' => 'a@example.com', 'username' => 'ama']);

    Notification::assertNothingSent();
});

it('alerts a forced change once, without the reason', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    $user->requireUsernameChange('offensive handle, reported by ticket 4411');
    $user->requireUsernameChange('again');

    Notification::assertSentToTimes($user, UsernameChangeRequiredNotification::class, 1);
    Notification::assertSentTo($user, UsernameChangeRequiredNotification::class, fn (UsernameChangeRequiredNotification $alert): bool => ! str_contains(json_encode($alert->toArray($user)), '4411'));
});

it('puts alerts on the configured channels', function (): void {
    config()->set('laranail.username.alerts.channels', ['database']);
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    $user->changeUsername('kofi');

    Notification::assertSentTo($user, UsernameChangedNotification::class, fn (UsernameChangedNotification $alert): bool => $alert->via($user) === ['database']);
});

it('reports a failing alert and still completes the change', function (): void {
    Notification::swap(new Illuminate\Notifications\ChannelManager(app()));
    config()->set('laranail.username.alerts.channels', ['database']);
    $reported = new ArrayObject;
    app()->instance(Illuminate\Contracts\Debug\ExceptionHandler::class, new class($reported) implements Illuminate\Contracts\Debug\ExceptionHandler
    {
        /** @param ArrayObject<int, Throwable> $reported */
        public function __construct(public ArrayObject $reported) {}

        public function report(Throwable $e): void
        {
            $this->reported->append($e);
        }

        public function shouldReport(Throwable $e): bool
        {
            return true;
        }

        public function render($request, Throwable $e): never
        {
            throw $e;
        }

        public function renderForConsole($output, Throwable $e): void {}
    });
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    // No notifications table in this suite: the database channel fails.
    $user->changeUsername('kofi');

    expect($user->fresh()?->username)->toBe('kofi')->and($reported->count())->toBeGreaterThan(0);
});

it('ships with alerts and the API switched off', function (): void {
    $defaults = require dirname(__DIR__) . '/config/laranail-username.php';

    expect($defaults['alerts']['enabled'])->toBeFalse()
        ->and($defaults['api']['enabled'])->toBeFalse();
});
