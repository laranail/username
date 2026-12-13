<?php

declare(strict_types=1);

use Simtabi\Laranail\Username\UsernameManager;
use Simtabi\Laranail\Username\Tests\Fixtures\User;
use Simtabi\Laranail\Username\Tests\Fixtures\Member;
use Simtabi\Laranail\Username\Tests\Fixtures\SoftUser;
use Simtabi\Laranail\Username\Availability\Availability;

beforeEach(function (): void {
    config()->set('laranail.username.reserve_days', 30);
});

it('reads a handle another live account holds as taken, whatever the case', function (): void {
    User::create(['email' => 'a@example.com', 'username' => 'Kofi']);

    expect(app(UsernameManager::class)->check('KOFI')->availability)->toBe(Availability::Taken);
});

it('does not count the asking account against itself', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    expect(app(UsernameManager::class)->check('ama')->availability)->toBe(Availability::Taken)
        ->and(app(UsernameManager::class)->check('ama', $user)->availability)->toBe(Availability::Available);
});

it('keeps a soft-deleted account holding its handle', function (): void {
    $user = SoftUser::create(['email' => 'a@example.com', 'username' => 'ama']);
    $user->delete();

    expect(app(UsernameManager::class)->check('ama')->availability)->toBe(Availability::Taken);
});

it('reads a released handle as reserved to others and available to its releaser', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);
    $user->changeUsername('kofi');

    expect(app(UsernameManager::class)->check('ama')->availability)->toBe(Availability::Reserved)
        ->and(app(UsernameManager::class)->check('ama', $user)->availability)->toBe(Availability::Available);
});

it('checks every configured model, each by its own column', function (): void {
    config()->set('laranail.username.models', [User::class, Member::class]);
    Member::create(['handle' => 'Esi']);

    expect(app(UsernameManager::class)->check('esi')->availability)->toBe(Availability::Taken);
});

it('passes only when the policies and availability both pass', function (): void {
    User::create(['email' => 'a@example.com', 'username' => 'ama']);
    $manager = app(UsernameManager::class);

    expect($manager->check('kofi.mensah')->passes())->toBeTrue()
        ->and($manager->check('ama')->passes())->toBeFalse()
        ->and($manager->check('x')->passes())->toBeFalse();
});

it('refuses a model that uses the trait without the contract, when it boots', function (): void {
    // Instantiating boots the model, and booting is where the trait checks the contract.
    expect(fn () => new class extends Illuminate\Foundation\Auth\User
    {
        use Simtabi\Laranail\Username\Concerns\HasUsername;
    })->toThrow(LogicException::class, 'UsernameHolder');
});
